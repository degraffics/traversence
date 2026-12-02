// tools/design-tests/place-popup.cjs: the place pop-up ("We need a location to search", Jason's drawing of 2026-11-12) shows
// its Town or ZIP box's words whole at 390 and 1280 (gate 1's look, 2026-12-02: "LOCAL: TOWN, Z" at 390). Read-only on the live
// page; with JS=<the build's location-scope.js> the build's script is served in its place.
// Run: node place-popup.cjs [site]   (TW_CSS= where the Play CDN is blocked)
const { chromium } = require('playwright'); const fs = require('fs');
const SITE = process.argv[2] || 'https://traversence.com', JS = process.env.JS || '', TW = process.env.TW_CSS ? fs.readFileSync(process.env.TW_CSS, 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p, x) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w + (x ? '  [' + x + ']' : '')); };
(async () => { const b = await chromium.launch();
  for (const w of [390, 360, 1280]) { const p = await b.newPage({ viewport: { width: w, height: 844 } });
    if (TW) await p.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(TW) + ';document.head.appendChild(s);})();' }));
    if (JS) await p.route(/\/js\/location-scope\.js/, r => r.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(JS, 'utf8') }));
    await p.goto(SITE + '/directory/', { waitUntil: 'networkidle' }); await p.waitForTimeout(1200);
    const r = await p.evaluate(() => { const i = document.querySelector('.tvpp .tv-pbox-in'); if (!i) return null;
      const c = document.createElement('canvas').getContext('2d'), s = getComputedStyle(i); c.font = `${s.fontWeight} ${s.fontSize} ${s.fontFamily}`;
      const txt = (s.textTransform === 'uppercase' ? i.placeholder.toUpperCase() : i.placeholder); const need = c.measureText(txt).width + txt.length * (parseFloat(s.letterSpacing) || 0);
      const room = i.clientWidth - parseFloat(s.paddingLeft) - parseFloat(s.paddingRight); return { ph: i.placeholder, need: Math.round(need), room: Math.round(room), size: s.fontSize, sw: document.documentElement.scrollWidth }; });
    t(`${w}: the pop-up opens with its Town or ZIP box`, !!r);
    if (r) { t(`${w}: "${r.ph}" fits whole (${r.need}px in ${r.room}px, ${r.size})`, r.need <= r.room); t(`${w}: no sideways scroll`, r.sw <= w); }
    await p.close(); }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0); })();
