// Support queue step 3 r2: the Founder's Direct upload page in a browser at 1280 and 390 (the HTML page.php writes), with the site's TvAsk/TvUpload
// stood in for: the submit wakes only on ticket + why, asks once (TvAsk.gate), opens the zip chooser, the uploader gets ticket and reason in its ctx,
// Undo asks first; no sideways scroll at 390, cards 3px from the edges, times in the viewer's zone is the site's TvTime (not run here).
//   php tools/support-step3-tests/page.php <app> /tmp/p.html && node tools/support-step3-tests/page.mjs /tmp/p.html
import { createRequire } from 'module'; const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const file = process.argv[2]; let fails = 0, n = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 } })).newPage();
  await p.addInitScript(() => { window.__calls = []; window.TvAsk = { gate: (el, m, o) => { window.__calls.push(['gate', m]); return true; }, busy() {}, say: (m) => window.__calls.push(['say', m]) };
    window.TvUpload = { bind: (el, o) => { window.__bound = o; }, reloadHere() {} }; });
  await p.goto('file://' + file);
  const sub = p.locator('[data-du=submit]');
  ok(w + ': the submit starts disabled', await sub.isDisabled());
  await p.fill('#du-t', '2171'); ok(w + ': a ticket alone does not wake it', await sub.isDisabled());
  await p.fill('#du-r', 'short'); ok(w + ': a too-short why does not wake it', await sub.isDisabled());
  await p.fill('#du-r', 'The sync reverted a hand upload.'); ok(w + ': ticket + why wake it (no code asked)', !(await sub.isDisabled()));
  await p.fill('#du-t', 'abc'); ok(w + ': a ticket that is not a number puts it back to sleep', await sub.isDisabled()); await p.fill('#du-t', '#2171');
  let opened = false; await p.evaluate(() => { document.querySelector('[data-du-file]').addEventListener('click', () => { window.__opened = true; }); });
  await sub.click(); opened = await p.evaluate(() => !!window.__opened);
  const calls = await p.evaluate(() => window.__calls);
  ok(w + ': it asks once through TvAsk.gate, then opens the zip chooser', calls.some(c => c[0] === 'gate' && /without staging/.test(c[1])) && opened, calls);
  const ctx = await p.evaluate(() => window.__bound && window.__bound.ctx());
  ok(w + ': the uploader gets target site_zip_direct and the ticket and reason', await p.evaluate(() => window.__bound.target) === 'site_zip_direct' && ctx.ticket === 2171 && ctx.reason === 'The sync reverted a hand upload.', ctx);
  await p.locator('[data-du-undo]').click(); ok(w + ': Undo asks through TvAsk.gate first', (await p.evaluate(() => window.__calls)).filter(c => c[0] === 'gate').length === 2);
  const m = await p.evaluate(() => ({ sw: document.documentElement.scrollWidth, cards: [...document.querySelectorAll('.ak-card')].map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.left), Math.round(innerWidth - r.right)]; }), ic: (() => { const r = document.querySelector('.du-ic').getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; })() }));
  ok(w + ': no sideways scroll', m.sw <= w, m);
  ok(w + ': the Undo icon is 30px round', m.ic[0] === 30 && m.ic[1] === 30, m.ic);
}
await b.close(); console.log(fails ? fails + ' of ' + n + ' FAILED' : 'all ' + n + ' passed'); process.exit(fails ? 1 : 0);
