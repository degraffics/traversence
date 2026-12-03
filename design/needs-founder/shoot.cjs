// design/needs-founder/shoot.cjs: #201's mockup at 1280 and 390, for the design gate: Needs Founder one at a time with one
// Decide; a brief still being written and a parked ticket in the Backlog; a Site health finding as a ticket with the Release
// & QA Engineering Lead; Site health's list folded under its count. Sample rows only.
const { chromium } = require('playwright'); const path = require('path');
(async () => { const b = await chromium.launch();
  for (const w of [1280, 390]) {
    const p = await b.newPage({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 });
    await p.goto('file://' + path.join(__dirname, 'mockup.html')); await p.waitForTimeout(300);
    console.log(w, 'scrollWidth', await p.evaluate(() => document.documentElement.scrollWidth));
    await p.screenshot({ path: path.join(__dirname, `needs-founder-${w}.png`), fullPage: true }); await p.close(); }
  await b.close(); })();
