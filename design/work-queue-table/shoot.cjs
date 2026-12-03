// design/work-queue-table/shoot.cjs: #186's mockup at 1280 and 390, for the design gate: the page (full), the Assign menu
// open on #182 and the toast after assigning (each in the viewport where it shows).
const { chromium } = require('playwright'); const path = require('path');
(async () => { const b = await chromium.launch();
  for (const w of [1280, 390]) {
    for (const st of ['', 'assign', 'toast']) {
      const p = await b.newPage({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 });
      await p.goto('file://' + path.join(__dirname, 'mockup.html') + (st ? '#' + st : '')); await p.waitForTimeout(300);
      if (st && w === 1280) await p.evaluate(() => window.scrollTo(0, 260));
      if (st && w === 390) await p.evaluate(() => window.scrollTo(0, 560));
      const sw = await p.evaluate(() => document.documentElement.scrollWidth); console.log(w, st || 'page', 'scrollWidth', sw);
      await p.screenshot({ path: path.join(__dirname, `work-queue${st ? '-' + st : ''}-${w}.png`), fullPage: !st }); await p.close(); } }
  await b.close(); })();
