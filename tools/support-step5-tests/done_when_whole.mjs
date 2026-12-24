// #21221 (Work #2387): the ticket page's Done-when box in Chromium at 1280 and 390. A 9-item, ~3,500-character Done-when pasted into the box is
// kept whole (no maxlength cut at all), the size line counts it live, Save Done-when stores it whole through /api/support.php → applyActions,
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
const shot = async (p, name, sel) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); const l = p.locator(sel).first(); await l.scrollIntoViewIfNeeded(); await p.addStyleTag({ content: '.st-sbar{visibility:hidden!important}' }); await l.screenshot({ path: `${shots}/${name}.png` }); await p.addStyleTag({ content: '.st-sbar{visibility:visible!important}' }); } };   // the element shot without the phone's fixed bottom bar over it (the page scrolls past it in use)
const openBlocks = p => p.evaluate(() => document.querySelectorAll('details.blk').forEach(d => { d.open = true; }));   // the page's sections only: never the ⋯ menu
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
try {
  const plain = 'rgb(94, 79, 60)';   // --st-meta: the size line's plain colour
  for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2 });
    await ctx.addCookies([{ name: 'T_ROLE', value: 'founder', url: base }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('dialog', d => { errs.push('browser dialog: ' + d.message()); d.dismiss(); });
    const size = async () => (await p.textContent('#dw-size')).trim();
    const sizeFits = () => p.evaluate(() => { const e = document.querySelector('#dw-size'); return e.scrollWidth <= e.clientWidth + 1; });
    const color = sel => p.evaluate(s => getComputedStyle(document.querySelector(s)).color, sel);
    await p.goto(base + '/ticket/' + cfg.tickets[String(w)]); await p.waitForLoadState('networkidle');
    ok(w + ': "Done-when now" lists 9 items', (await p.locator('#st-dwnow li').count()) === 9);
    ok(w + ': the box has no maxlength (no browser cut: the server refuses past 8,000, naming it)', (await p.getAttribute('#dw-text', 'maxlength')) === null);
    await openBlocks(p); await p.click('[data-st=dwedit]');
    await p.fill('#dw-text', '');
    ok(w + ': empty box: the size line says the limits', (await size()) === 'Up to 8,000 characters; Verify reads up to 20 items of up to 1,000 characters each.', await size());
    const longer = cfg.dw9 + '\n10. One more check: the page at 390 has no sideways scroll.';
    await p.fill('#dw-text', longer);
    ok(w + ': a ~3,900-character paste is kept whole in the box', (await p.inputValue('#dw-text')) === longer);
    ok(w + ': the size line counts it (en-US numbers, a full stop), plain colour', /^\d,\d{3} of 8,000 characters, 10 items\.$/.test(await size()) && (await color('#dw-size')) === plain, [await size(), await color('#dw-size')]);
    await shot(p, 'donewhen-box-' + w, '#st-dwform');
    await p.fill('#dw-cite', 'Work #2387 move 21253'); await p.fill('#dw-why', 'the full Done-when, read whole');
    await Promise.all([p.waitForEvent('load', { timeout: 15000 }), p.click('[data-st=dwapply]')]); await p.waitForLoadState('networkidle');   // a saved change reloads the page
    ok(w + ': saved whole: "Done-when now" lists 10 items', (await p.locator('#st-dwnow li').count()) === 10);
    await openBlocks(p); await p.click('[data-st=dwedit]');
    await p.fill('#dw-text', Array.from({ length: 21 }, (_, i) => (i + 1) + '. check ' + (i + 1)).join('\n'));
    ok(w + ': 21 items: the size line says what to do, wraps, amber', / 21 items: Verify reads up to 20; join some items or split the ticket before Save\.$/.test(await size()) && await sizeFits() && (await color('#dw-size')) === 'rgb(143, 86, 0)', [await size(), await color('#dw-size')]);
    await shot(p, 'donewhen-over-' + w, '#st-dwform');
    await p.fill('#dw-cite', 'Work #2387'); await p.fill('#dw-why', 'too many items');
    await p.click('[data-st=dwapply]'); await p.waitForTimeout(900);
    const note = ((await p.textContent('[data-st-dw]')) || '').trim();
    ok(w + ': Save with 21 items: refused once, in the form\'s note (a sentence), naming 20; no second notice', /^The Done-when has 21 items; Verify reads up to 20: join some items or split the ticket \(nothing was cut\)\.$/.test(note) && (await p.locator('#st-dwform ~ .tv-note, #st-dwform .tv-note, .tv-note-lb').count()) === 0, note);
    const fresh = await p.evaluate(u => fetch(u).then(r => r.text()), base + '/ticket/' + cfg.tickets[String(w)]);   // the thread as the page shows it on its next load
    ok(w + ': Save with 21 items: the thread has its "Refused (" line, naming 20', /Refused \(page, [^)]*\): set_field: the Done-when has 21 items; Verify reads up to 20: join some items or split the ticket/.test(fresh));
    await p.type('#dw-text', ' ');
    ok(w + ': typing in the box clears the old refusal (the size line says what is true)', await p.isHidden('[data-st-dw]'));
    await p.fill('#dw-text', '1. short\n2. ' + 'y'.repeat(1001));
    ok(w + ': an item over 1,000: the size line names it and the fix', /: item 2 is 1,001 characters, over the 1,000 Verify reads; split it before Save\.$/.test(await size()) && await sizeFits(), await size());
    const big = 'z '.repeat(4500).trim();
    await p.fill('#dw-text', big);
    ok(w + ': a 9,000-character paste is not cut; the size line says how far over', (await p.inputValue('#dw-text')).length === big.length && /^8,999 of 8,000 characters: 999 over; shorten it or split the ticket before Save\.$/.test(await size()) && await sizeFits(), await size());
    await shot(p, 'donewhen-long-' + w, '#st-dwform');
    await p.click('[data-st=dwcancel]');
    ok(w + ': no sideways scroll', await noScroll(p));
    await p.goto(base + '/ticket/' + cfg.held); await p.waitForLoadState('networkidle'); await openBlocks(p);
    const held = (await p.textContent('[data-st-dwover]')).trim();
    ok(w + ': held: the note says Verify is held, why, and the fix', held === 'Verify is held: this Done-when has 23 items and Verify reads up to 20. Join some items or split the ticket (nothing was cut).', held);
    ok(w + ': held: lines past 20 say "not read by Verify" in words, amber', (await p.locator('#st-dwnow li:has-text("· not read by Verify")').count()) === 3 && (await color('#st-dwnow li:nth-child(21)')) === 'rgb(143, 86, 0)' && (await color('#st-dwnow li:nth-child(20)')) !== 'rgb(143, 86, 0)');
    const vt = await p.evaluate(() => { const v = document.querySelector('[data-st=verify]'); return v ? [v.disabled, v.title] : null; });
    ok(w + ': held: Verify now is greyed with the reason', vt && vt[0] === true && /^Verify is held: this Done-when has 23 items and Verify reads up to 20\. Join some items or split the ticket \(nothing was cut\)\. Details, Done-when ✎ fixes it\.$/.test(vt[1]), vt);
    await shot(p, 'donewhen-held-' + w, '#st-dwnow');
    await p.click('[data-st=dwfix]');
    ok(w + ': held: its ✎ opens the Done-when form right there', await p.isVisible('#dw-text'));
    ok(w + ': no sideways scroll (held)', await noScroll(p));
    ok(w + ': no page error, no browser dialog', errs.length === 0, errs);
    await ctx.close();
  }
} finally { await b.close(); srv.kill(); }
console.log('\n' + n + ' checks, ' + fails + ' failed'); process.exit(fails ? 1 : 0);
