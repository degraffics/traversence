// the rendered Work queue (R1) at 390 and 1280: no sideways scroll, the badges in place; screens saved
//   node look.js <folder with wq-page.html> <admin-control.js> [screens folder] [prefix]
const { chromium } = require('playwright'); const fs = require('fs');
const [dir, js0, shots, pre] = process.argv.slice(2); const page0 = fs.readFileSync(dir + '/wq-page.html', 'utf8'); const js = fs.readFileSync(js0, 'utf8');
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [390, 1280]) {
    const p = await b.newPage({ viewport: { width: W, height: 900 } });
    await p.route('**/*', r => r.request().url().startsWith('http://bench/') ? r.fulfill({ contentType: 'text/html', body: page0 }) : r.fulfill({ status: 404, body: '' }));
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m) { this.said.push(m); }, busy() {}, gate() { return true; }, statuses() {} }; });
    await p.goto('http://bench/admin/config/control'); await p.addScriptTag({ content: js });
    const sw = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': no sideways scroll (' + sw + ')', sw <= 0);
    t(W + ': a Held badge in amber', await p.evaluate(() => { const h = document.querySelector('.wq-hb-h'); return !!h && getComputedStyle(h).color === 'rgb(143, 86, 0)'; }));
    t(W + ': a Ready to Run badge', (await p.$$('.wq-hb-r')).length > 0);
    t(W + ': a held row says its reason', ((await p.textContent('.wq-hold')) || '').includes('Held:'));
    if (shots) await p.screenshot({ path: shots + '/' + (pre || 'wq') + '-' + W + '.png', fullPage: true });
    await p.close();
  }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
})();
