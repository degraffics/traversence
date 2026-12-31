const { chromium } = require('playwright'); const fs = require('fs');
const B = '/home/user/traversence/handoffs/337-r1/build/website/js/';
(async () => {
  const b = await chromium.launch();
  const res = [];
  for (const [name, file, id] of [['unclaimed','c8807.html',8807],['claimed','c8916.html',8916],['admin','c8807a.html',8807]]) for (const w of [390,1280]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, ...(w===390?{userAgent:'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1', isMobile:true, hasTouch:true}:{}) });
    const p = await ctx.newPage();
    await p.route('**/listing/view.php*', r => r.fulfill({ contentType: 'text/html', body: fs.readFileSync(file, 'utf8') }));
    await p.route('**/js/engage.js*', r => r.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(B+'engage.js','utf8') }));
    await p.route('**/js/short-link.js*', r => r.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(B+'short-link.js','utf8') }));
    await p.goto('https://traversence.com/listing/view.php?id='+id, { waitUntil: 'networkidle', timeout: 60000 }).catch(()=>{});
    await p.waitForTimeout(800);
    const m = await p.evaluate(() => { const vis = e => e && e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden';
      const more=[...document.querySelectorAll('.eg-more,.lv-tk-b')].filter(vis); const r=more[0]?.getBoundingClientRect(); const lk=document.querySelector('.lv-card .tv-link')?.getBoundingClientRect();
      return { sw: document.documentElement.scrollWidth, mores: more.length, inCorner: !!more[0]?.closest('.lv-card'), more: r && [r.x|0,r.y|0,r.width|0,r.height|0], link: lk && [lk.x|0,lk.y|0,lk.width|0,lk.height|0], admin: !!document.querySelector('.lv-admin'), claim: [...document.querySelectorAll('a[href*="/claim.php?listing"]:not([href*=contribute])')].filter(vis).map(a=>a.textContent.trim()) }; });
    await p.screenshot({ path: `shots/${name}-${w}.png` });
    await p.click('.lv-card .eg-more'); await p.waitForTimeout(400);
    const items = await p.evaluate(() => [...document.querySelectorAll('.eg-ml:not([hidden]) [role=menuitem]')].map(e => e.textContent.trim().replace(/\s+/g,' ').slice(0,40)));
    await p.screenshot({ path: `shots/${name}-${w}-menu.png` });
    // Esc closes; outside click closes
    await p.keyboard.press('Escape'); const esc = await p.evaluate(() => !document.querySelector('.eg-ml:not([hidden])'));
    res.push({ name, w, ...m, items, esc });
    await ctx.close();
  }
  console.log(JSON.stringify(res, null, 1)); await b.close();
})();
