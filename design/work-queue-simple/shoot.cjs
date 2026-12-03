// design/work-queue-simple/shoot.cjs: the simplified Work queue at 1280 and 390: the page, the Filter dropdown, the ⋯ menu, empty.
const { chromium } = require('playwright'); const path = require('path');
(async () => { const b = await chromium.launch();
  for (const w of [1280, 390]) for (const st of ['', 'filter', 'more', 'empty']) {
    const p = await b.newPage({ viewport: { width: w, height: w === 390 ? 844 : 800 }, deviceScaleFactor: 1 });
    await p.goto('file://' + path.join(__dirname, 'mockup.html') + (st ? '#' + st : '')); await p.waitForTimeout(200);
    console.log(w, st || 'page', 'scrollWidth', await p.evaluate(() => document.documentElement.scrollWidth));
    await p.screenshot({ path: path.join(__dirname, `work-queue${st ? '-' + st : ''}-${w}.png`), fullPage: true }); await p.close(); }
  await b.close(); })();
