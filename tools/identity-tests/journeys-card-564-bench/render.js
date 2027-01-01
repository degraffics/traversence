// #564's renders: /admin/journeys.php's cards at 1280 and 390 on #555's bench (staffcan-pages-555-bench: setup.php, tables.sql, php -S 127.0.0.1:8564), as the test Executive and Staff in Content.
//   node render.js <out dir> <before|after>   prints each width, sideways scroll, row heights and, per card, the count line's lines and icon size
const { chromium } = require('playwright');
const [out, tag] = process.argv.slice(2);
(async () => {
  const b = await chromium.launch();
  for (const who of ['exec', 'staffcon']) for (const view of ['traversence', 'contributors']) for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w > 500 ? 900 : 844 }, deviceScaleFactor: 1 });
    await ctx.addCookies([{ name: 'traversence_session', value: 'bench' + who, domain: '127.0.0.1', path: '/' }]);
    const p = await ctx.newPage();
    const r = await p.goto('http://127.0.0.1:8564/admin/journeys.php?view=' + view, { waitUntil: 'load' });
    const m = await p.evaluate(() => {
      const rows = [...document.querySelectorAll('.jm-row')];
      const lines = rows.map(row => { const c = row.querySelector('.jm-c'); if (!c) return null; const tops = new Set([...c.querySelectorAll('.jm-n')].map(n => Math.round(n.getBoundingClientRect().top))); const i = c.querySelector('.jm-i'); return { lines: tops.size, icon: i ? Math.round(i.getBoundingClientRect().width) : 0 }; });
      return { sw: document.documentElement.scrollWidth, vw: window.innerWidth, rows: rows.length, rowH: rows.map(x => Math.round(x.getBoundingClientRect().height)), counts: lines };
    });
    const name = `${tag}-${who}-${view}-${w}`;
    await p.screenshot({ path: `${out}/${name}.png`, fullPage: true });
    console.log(`${name}: HTTP ${r.status()}, ${m.sw} wide in ${m.vw}${m.sw > m.vw ? ' SIDEWAYS SCROLL' : ''}, rows ${m.rows} heights ${m.rowH.join('/')}, counts ${JSON.stringify(m.counts)}`);
    await ctx.close();
  }
  await b.close();
})();
