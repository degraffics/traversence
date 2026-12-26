// scratch: renders #2372 R3b-1's states at 1280 and 390 from the real page (render harness), pressing the page's own buttons
const { chromium } = require('playwright');
async function vis(p, sels) { for (const s of sels) { const l = p.locator(s); const n = await l.count(); for (let i = 0; i < n; i++) if (await l.nth(i).isVisible()) return l.nth(i); } throw new Error('none visible: ' + sels.join(', ')); }
const base = 'http://127.0.0.1:8377/qr/cart.php?look=new';
const states = (process.argv[2] || 'review,tax,placing,neterr,unknown,done,resolving,regfail,timeout,cancelled,regdone,partial').split(',');
const out = process.argv[3] || '.';
(async () => {
  const b = await chromium.launch();
  for (const st of states) for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 });
    await ctx.addCookies([{ name: 'st', value: st, url: 'http://127.0.0.1:8377/' }]);
    const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', e => errs.push(e.message)); p.on('console', m => { if (m.type() === 'error') errs.push(m.text()); });
    await p.route(/intuit\.com|api\.qr\.php/, r => r.fulfill({ status: 200, body: '' }));
    if (st === 'placing') await p.route('**/api/go-codes.php', async r => { const d = r.request().postDataJSON() || {}; if (d.action === 'hold_place') return; return r.continue(); });
    if (st === 'neterr') await p.route('**/api/go-codes.php', async r => { const d = r.request().postDataJSON() || {}; if (d.action === 'hold_place') return r.abort('internetdisconnected'); return r.continue(); });
    await p.goto(base); await p.waitForTimeout(800);
    await (await vis(p, ['#tvc-go', '#tvc-gob', '#tvc-dock a'])).click();
    await p.waitForTimeout(600);
    for (let i = 0; i < 4; i++) {   // through the steps to Review
      if (await p.locator('#tvc-s-review').isVisible().catch(() => false)) break;
      await (await vis(p, ['#tvc-co [data-next]', '#tvc-cob'])).click(); await p.waitForTimeout(600);
    }
    if (st !== 'review') {
      await (await vis(p, ['#tvc-co [data-next]', '#tvc-cob'])).click(); await p.waitForTimeout(st === 'placing' ? 400 : 1500);
    }
    await p.screenshot({ path: `${out}/${st}-${w}.png`, fullPage: true });
    if (w === 390) await p.screenshot({ path: `${out}/${st}-390-screen.png` });
    const sideways = await p.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    errs.splice(0, errs.length, ...errs.filter(e => !/400/.test(e))); console.log(st, w, errs.length ? 'ERR ' + errs.join(' | ').slice(0, 300) : 'ok', sideways ? 'SIDEWAYS' : '');
    await ctx.close();
  }
  await b.close();
})();
