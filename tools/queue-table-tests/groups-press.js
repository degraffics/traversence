// tools/queue-table-tests/groups-press.js: #370's Done when shown on the page, at 1280 and 390 (the verify's "not shown"):
// the live mirror's Work queue page (groups-page.php renders it and answers config/wq from its own database) with the live
// admin-control.js. Seven folds in order, Done last and closed; each fold's summary shows its count, equal to its rows; a
// closed ticket is in Done and in no working fold; every sortable header is a button with aria-sort that toggles asc/desc
// and reads that fold again in that order; at 390 the rows are cards with a Sort select that sorts; no sideways scroll.
//   php groups-page.php <live sync-app> <out> && node groups-press.js <out> <live sync-storage/js/admin-control.js> [screens folder]
// (playwright from NODE_PATH; the bench's DB_* as for groups-page.php)
const { chromium } = require('playwright'); const fs = require('fs'); const { execFileSync } = require('child_process'); const path = require('path');
const [dir, ctl, shots] = process.argv.slice(2);
const page0 = fs.readFileSync(dir + '/wq-page.html', 'utf8'), { bench, ids } = JSON.parse(fs.readFileSync(dir + '/ids.json', 'utf8'));
const serve = qs => execFileSync('php', [path.join(__dirname, 'groups-page.php'), 'serve', bench, qs], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
const KEYS = ['needs', 'planning', 'building', 'implementation', 'confirmation', 'stuck', 'done'];
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: W, height: 900 } }); const p = await ctx.newPage(); const gets = [];
    await p.route('**/*', async r => {
      const u = r.request().url();
      if (u.includes('/admin/api/config/wq')) { gets.push(u); return r.fulfill({ contentType: 'application/json', body: serve(u.split('?')[1] || '') }); }
      if (u.startsWith('http://bench/')) return r.fulfill({ contentType: 'text/html', body: page0 });
      return r.fulfill({ status: 404, body: '' });
    });
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m) { this.said.push(m); }, busy() {}, gate() { return true; }, statuses() {}, ask() { return Promise.resolve(''); }, choose() { return Promise.resolve(''); } };
      window.TvTime = { fmt(iso) { return iso; }, paint() {} }; });
    await p.goto('http://bench/admin/config/control'); await p.addScriptTag({ content: fs.readFileSync(ctl, 'utf8') }); await p.waitForTimeout(800);
    const order = await p.evaluate(() => [...document.querySelectorAll('#cb-wq details.wq-sec')].map(d => d.getAttribute('data-wq-sec')));
    t(W + ': seven folds in order, Done last (' + order.join(', ') + ')', JSON.stringify(order) === JSON.stringify(KEYS));
    t(W + ': Done starts closed (out of the working list)', await p.evaluate(() => !document.querySelector('details.wq-sec[data-wq-sec="done"]').open));
    const expect = { needs: 1, planning: 3, building: 2, implementation: 1, confirmation: 0, stuck: 1, done: 2 };
    const shown = await p.evaluate(() => Object.fromEntries([...document.querySelectorAll('#cb-wq [data-wq-sn]')].map(n => [n.getAttribute('data-wq-sn'), +n.textContent])));
    t(W + ': each fold\'s summary shows its count (' + JSON.stringify(shown) + ')', KEYS.every(k => shown[k] === expect[k]));
    t(W + ': the counts were read from config/wq', gets.some(u => u.includes('sec=counts')));
    await p.evaluate(() => document.querySelectorAll('#cb-wq details.wq-sec').forEach(d => { d.open = true; })); await p.waitForTimeout(1200);
    const rows = await p.evaluate(() => Object.fromEntries([...document.querySelectorAll('#cb-wq details.wq-sec')].map(d => [d.getAttribute('data-wq-sec'), [...d.querySelectorAll('tbody tr[data-wqt-id]')].map(r => +r.getAttribute('data-wqt-id'))])));
    t(W + ': every fold\'s rows equal its count', KEYS.every(k => (rows[k] || []).length === expect[k]));
    t(W + ': the closed tickets are in Done and in no working fold', ids.done.every(i => rows.done.includes(i)) && KEYS.filter(k => k !== 'done').every(k => !ids.done.some(i => (rows[k] || []).includes(i))));
    t(W + ': each stage\'s tickets sit in their own fold', ['needs', 'planning', 'building', 'implementation', 'stuck'].every(k => ids[k].every(i => rows[k].includes(i))));
    const sw = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': no sideways scroll with every fold open (' + sw + ')', sw <= 0);
    if (shots) await p.screenshot({ path: shots + '/groups-' + W + '.png', fullPage: true });
    const titles = () => p.evaluate(() => [...document.querySelectorAll('details[data-wq-sec="planning"] tbody tr .wq-tt')].map(x => x.textContent));
    const az = ['Alpha planning two', 'Mike planning three', 'Zeta planning'];
    if (W === 1280) {
      const hb = await p.evaluate(() => [...document.querySelectorAll('details[data-wq-sec="planning"] thead th')].filter(th => th.querySelector('button[data-wqt-sort]')).map(th => [th.querySelector('button').getAttribute('data-wqt-sort'), th.getAttribute('aria-sort'), getComputedStyle(th).display !== 'none']));
      t('1280: the sortable headers are visible buttons with aria-sort (' + hb.map(x => x[0]).join(', ') + ')', hb.length >= 6 && hb.every(x => x[1] === 'none' && x[2]));
      for (const [k] of hb) {
        let n0 = gets.length; await p.click('details[data-wq-sec="planning"] thead button[data-wqt-sort="' + k + '"]'); await p.waitForTimeout(500);
        const a1 = await p.evaluate(k => document.querySelector('details[data-wq-sec="planning"] thead button[data-wqt-sort="' + k + '"]').closest('th').getAttribute('aria-sort'), k);
        const q1 = gets.slice(n0).some(u => u.includes('sec=planning') && u.includes('sort=' + k) && u.includes('dir=asc'));
        n0 = gets.length; await p.click('details[data-wq-sec="planning"] thead button[data-wqt-sort="' + k + '"]'); await p.waitForTimeout(500);
        const a2 = await p.evaluate(k => document.querySelector('details[data-wq-sec="planning"] thead button[data-wqt-sort="' + k + '"]').closest('th').getAttribute('aria-sort'), k);
        const q2 = gets.slice(n0).some(u => u.includes('sec=planning') && u.includes('sort=' + k) && u.includes('dir=desc'));
        t('1280: ' + k + ' sorts: ascending, then descending, reading the fold again each time', a1 === 'ascending' && q1 && a2 === 'descending' && q2);
      }
      await p.click('details[data-wq-sec="planning"] thead button[data-wqt-sort="title"]'); await p.waitForTimeout(500);
      const t1 = await titles(); await p.click('details[data-wq-sec="planning"] thead button[data-wqt-sort="title"]'); await p.waitForTimeout(500); const t2 = await titles();
      t('1280: Title A→Z then Z→A on the page (' + t1.join(' | ') + ')', JSON.stringify(t1) === JSON.stringify(az) && JSON.stringify(t2) === JSON.stringify([...az].reverse()));
      t('1280: sorting one fold leaves the others\' order alone', await p.evaluate(() => !document.querySelector('details[data-wq-sec="done"] thead [aria-sort="ascending"], details[data-wq-sec="done"] thead [aria-sort="descending"]')));
    } else {
      const card = await p.evaluate(() => { const d = document.querySelector('details[data-wq-sec="planning"]'); const th = d.querySelector('thead'), sel = d.querySelector('[data-wq-cardsort]');
        return { head: getComputedStyle(th).display, sel: sel ? getComputedStyle(sel).display : 'missing', opts: sel ? sel.querySelectorAll('option').length : 0 }; });
      t('390: rows are cards (no header) with a Sort select shown (' + JSON.stringify(card) + ')', card.head === 'none' && card.sel !== 'none' && card.sel !== 'missing' && card.opts >= 13);
      const n0 = gets.length; await p.selectOption('details[data-wq-sec="planning"] select[data-wqt-sort-sel]', 'title:desc'); await p.waitForTimeout(600);
      t('390: choosing "Title (high to low)" reads the fold again in that order', gets.slice(n0).some(u => u.includes('sec=planning') && u.includes('sort=title') && u.includes('dir=desc')) && JSON.stringify(await titles()) === JSON.stringify([...az].reverse()));
      await p.selectOption('details[data-wq-sec="planning"] select[data-wqt-sort-sel]', 'title:asc'); await p.waitForTimeout(600);
      t('390: and "Title (low to high)" A→Z', JSON.stringify(await titles()) === JSON.stringify(az));
      const sw2 = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      t('390: still no sideways scroll after sorting (' + sw2 + ')', sw2 <= 0);
    }
    await ctx.close();
  }
  await b.close(); console.log('\n' + ok + ' passed, ' + bad + ' failed'); process.exit(bad ? 1 : 0);
})();
