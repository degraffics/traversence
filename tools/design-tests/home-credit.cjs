// tools/design-tests/home-credit.cjs: the home page's section cards at 390: a stock photo's credit ("Photo: … on …" with its
// i, Jason 2026-11-17) never covers the card's round icon (gate 1's look at 390, 2026-12-02). Read-only on the live page; with
// CSS=<the build's rule> the rule is added in the browser, so before and after read the same live page.
// Run: node home-credit.cjs [site]   (TW_CSS=<a local Tailwind build> where the Play CDN is blocked)
const { chromium } = require('playwright'); const fs = require('fs');
const SITE = process.argv[2] || 'https://traversence.com', CSS = process.env.CSS || '', TW = process.env.TW_CSS ? fs.readFileSync(process.env.TW_CSS, 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p, x) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w + (x ? '  [' + x + ']' : '')); };
(async () => { const b = await chromium.launch();
  for (const w of [390, 1280]) { const p = await b.newPage({ viewport: { width: w, height: 900 } });
    if (TW) await p.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(TW) + ';document.head.appendChild(s);})();' }));
    await p.goto(SITE + '/', { waitUntil: 'networkidle' }); if (CSS) await p.addStyleTag({ content: CSS }); await p.waitForTimeout(500);
    const r = await p.evaluate(() => [...document.querySelectorAll('.hm-door.hm-stk')].map(d => { const a = d.querySelector('.tv-stk summary').getBoundingClientRect(), i = d.querySelector('.ic').getBoundingClientRect(); return { by: !!d.querySelector('.tv-stk-by') && d.querySelector('.tv-stk-by').getBoundingClientRect().width > 0, overlap: !(a.bottom <= i.top || a.top >= i.bottom || a.right <= i.left || a.left >= i.right) }; }));
    t(`${w}: cards with a stock photo found`, r.length > 0, String(r.length));
    t(`${w}: the credit never covers the icon`, r.length && r.every(x => !x.overlap), JSON.stringify(r));
    t(`${w}: the by line still shows`, r.length && r.every(x => x.by));
    await p.close(); }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0); })();
