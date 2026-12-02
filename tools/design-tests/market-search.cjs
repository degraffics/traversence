// tools/design-tests/market-search.cjs: the Marketplace's view has one filled button, Post something, in brand brown; Search is
// outlined in brand brown, never filled umber (brand.md §4; gate 1's look at 390, 2026-12-02). Read-only on the live page; with
// BUILD=<the build's market/index.php> LIVE=<the live copy> the build's changed lines are swapped into the served page.
// Run: node market-search.cjs [site]   (TW_CSS= where the Play CDN is blocked)
const { chromium } = require('playwright'); const fs = require('fs');
const SITE = process.argv[2] || 'https://traversence.com', BUILD = process.env.BUILD ? fs.readFileSync(process.env.BUILD, 'utf8').split('\n') : null, LIVE = process.env.LIVE ? fs.readFileSync(process.env.LIVE, 'utf8').split('\n') : null, TW = process.env.TW_CSS ? fs.readFileSync(process.env.TW_CSS, 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p, x) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w + (x ? '  [' + x + ']' : '')); };
(async () => { const b = await chromium.launch();
  for (const w of [390, 1280]) { const p = await b.newPage({ viewport: { width: w, height: 900 } });
    if (TW) await p.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(TW) + ';document.head.appendChild(s);})();' }));
    if (BUILD) { const sw = []; LIVE.forEach((l, i) => { if (l !== BUILD[i]) sw.push([l.trim(), BUILD[i].trim()]); });
      await p.route(u => new URL(u).pathname === '/market/', async r => { const res = await r.fetch(); let h = await res.text(); for (const [a, z] of sw) { if (!h.includes(a)) throw new Error('the live page lacks a changed line'); h = h.replace(a, z); } r.fulfill({ response: res, body: h }); }); }
    await p.goto(SITE + '/market/', { waitUntil: 'networkidle' }); await p.waitForTimeout(400);
    const r = await p.evaluate(() => { const filled = [...document.querySelectorAll('main a, main button')].filter(e => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); const bg = s.backgroundColor; return r.width && r.height && s.visibility !== 'hidden' && !e.closest('[hidden], details:not([open]) > :not(summary)') && r.bottom > 0 && r.top < innerHeight * 3 && bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent' && (() => { const m = bg.match(/\d+/g).map(Number); return (m[0] + m[1] + m[2]) / 3 < 110; })(); }).map(e => e.textContent.trim().slice(0, 20));
      const s = [...document.querySelectorAll('button.mk-b2.go')].find(e => e.textContent.trim() === 'Search'); const cs = getComputedStyle(s); return { filled, sbg: cs.backgroundColor, sfg: cs.color }; });
    t(`${w}: Search is outlined, not filled`, r.sbg === 'rgba(0, 0, 0, 0)', r.sbg);
    t(`${w}: one dark filled button in view, Post something`, r.filled.length === 1 && /Post something/.test(r.filled[0]), r.filled.join(' | '));
    await p.close(); }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0); })();
