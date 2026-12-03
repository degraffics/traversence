// design/work-queue-table/shoot.cjs: #186's mockup at 1280 and 390, for the design gate: the page (full) and each state
// (the Assign menu, the toast with Undo, a failed assign, an empty Needs Founder, loading, Ready to run opened).
const { chromium } = require('playwright'); const path = require('path');
(async () => { const b = await chromium.launch();
  for (const w of [1280, 390]) {
    for (const st of ['', 'assign', 'toast', 'fail', 'empty', 'loading', 'ready']) {
      const p = await b.newPage({ viewport: { width: w, height: w === 390 ? 844 : 900 }, deviceScaleFactor: 1 });
      await p.goto('file://' + path.join(__dirname, 'mockup.html') + (st ? '#' + st : '')); await p.waitForTimeout(300);
      if (st === 'assign' || st === 'toast' || st === 'fail') await p.evaluate(() => { const r = document.querySelector('#m182') || document.querySelectorAll('.cd')[4]; if (r) window.scrollTo(0, r.getBoundingClientRect().top + scrollY - 200); });
      const sw = await p.evaluate(() => document.documentElement.scrollWidth); console.log(w, st || 'page', 'scrollWidth', sw);
      const full = !st || st === 'empty' || st === 'loading' || st === 'ready';
      await p.screenshot({ path: path.join(__dirname, `work-queue${st ? '-' + st : ''}-${w}.png`), fullPage: full }); await p.close(); } }
  await b.close(); })();
