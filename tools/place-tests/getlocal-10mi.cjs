// tools/place-tests/getlocal-10mi.cjs: Get Local opens a chosen place within 10 mi (decisions/0053; faq.md "Distance"; gate 1's
// "Set my place and distance"). Read-only against the live page: with BUILD=<the build's directory/index.php>, the two changed
// lines are applied to the served page in the browser (the build's own words), so before and after run on the same live data.
// Run: node getlocal-10mi.cjs [<build index.php>]   (no argument: the live page as it is, which should fail before the release)
const { chromium } = require('playwright'); const fs = require('fs');
const SITE = process.env.SITE || 'https://traversence.com', BUILD = process.argv[2] || '', TW = process.env.TW_CSS || '';
const LIVE = BUILD ? fs.readFileSync(process.env.LIVE || '', 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w); };
(async () => {
  const b = await chromium.launch();
  for (const w of [390, 1280]) {
    const ctx = await b.newContext({ viewport: { width: w, height: 900 } }); const p = await ctx.newPage();
    if (TW) await p.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(fs.readFileSync(TW, 'utf8')) + ';document.head.appendChild(s);})();' }));
    if (BUILD) {   // the build's changed lines, swapped into the served page
      const nb = fs.readFileSync(BUILD, 'utf8').split('\n'), ol = LIVE.split('\n'); const swaps = [];
      ol.forEach((l, i) => { if (l !== nb[i]) swaps.push([l.trim(), nb[i].trim()]); });
      await p.route(u => new URL(u).pathname === '/directory/', async r => { const res = await r.fetch(); let h = await res.text(); for (const [a, z] of swaps) { if (!h.includes(a)) throw new Error('the live page lacks a changed line'); h = h.replace(a, z); } r.fulfill({ response: res, body: h }); });
    }
    const dist = async () => ((await p.locator('#dr-sent [data-tok="dist"]').first().innerText().catch(() => '')) || '').replace(/[▾\s]+/g, ' ').trim();
    const pick = async (town) => {
      let box = p.locator('.tvpp .tv-pbox-in').first();
      if (!(await box.isVisible().catch(() => false))) { await p.locator('#dr-where').first().click(); box = p.locator('.tvpp .tv-pbox-in').first(); }
      await box.fill(''); await box.type(town, { delay: 40 }); await p.waitForTimeout(1800);
      await p.locator('[role=option]:visible').filter({ hasText: new RegExp(town.split(',')[0], 'i') }).first().click(); await p.waitForTimeout(2000);
    };
    await p.goto(SITE + '/directory/', { waitUntil: 'networkidle' }); await p.waitForTimeout(1200);
    await pick('Show Low');
    t(`${w}: choosing Show Low opens within 10 mi (was "${await dist()}")`, (await dist()) === '10 mi');
    const head = (await p.locator('#dr-sent').innerText().catch(() => '')).replace(/\s+/g, ' ');
    t(`${w}: the sentence names Show Low and 10 mi`, /10 mi/.test(head) && /Show Low/i.test(head));
    await p.locator('#dr-sent [data-tok="dist"]').first().click(); await p.locator('#dr-pop [data-dist="25"]').click(); await p.waitForTimeout(2000);
    t(`${w}: 25 mi chosen reads 25 mi`, (await dist()) === '25 mi');
    await p.locator('#dr-sent [data-tok="place"], #dr-where').first().click(); await p.waitForTimeout(600);
    await pick('Holbrook');
    t(`${w}: a new place goes back to 10 mi (faq.md "Distance"; was "${await dist()}")`, (await dist()) === '10 mi');
    await ctx.close();
  }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.message.slice(0, 200)); process.exit(1); });
