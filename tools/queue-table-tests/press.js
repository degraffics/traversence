// The Work queue table's presses at 390 and 1280 (the overhaul's §2): the page from table.php, the kit's lists filled from
// config/wq (serve.php on the bench), the control API stubbed (posts recorded). No sideways scroll; the folds; rows in the
// tables; "/" searches; the Assign menu (top roles for the area first, Show all roles, ×, Esc, a click outside); assigning
// posts qassign with the role, a toast says the answer and every table reads its rows again (no page reload); the row's
// one button (Take it) and its ⋯ act in place; a phone shows each row as a card.
//   node press.js <bench root> <folder with wq-page.html, ids.json> <admin-kit.js> <tv-table.js> <admin-control.js> [screens]
const { chromium } = require('playwright'); const fs = require('fs'); const { execFileSync } = require('child_process'); const path = require('path');
const [S, dir, kit, tvt, ctl, shots] = process.argv.slice(2);
const page0 = fs.readFileSync(dir + '/wq-page.html', 'utf8'), ids = JSON.parse(fs.readFileSync(dir + '/ids.json', 'utf8'));
const serve = qs => execFileSync('php', [path.join(__dirname, 'serve.php'), S, qs], { encoding: 'utf8' });
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [390, 1280]) {
    const p = await b.newPage({ viewport: { width: W, height: 900 } }); const posts = [], gets = []; let reloads = 0;
    await p.route('**/*', async r => {
      const u = r.request().url();
      if (u.includes('/admin/api/config/wq')) { gets.push(u); return r.fulfill({ contentType: 'application/json', body: serve(u.split('?')[1] || '') }); }
      if (u.includes('/admin/api/config/control')) { const bd = JSON.parse(r.request().postData() || '{}'); posts.push(bd); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, id: bd.id, message: 'answered ' + bd.action + (bd.owner ? ' to ' + bd.owner : '') }) }); }
      if (u.includes('/admin/api/csrf') || u.includes('csrf')) return r.fulfill({ contentType: 'application/json', body: '{"ok":true,"token":"x"}' });
      if (u.startsWith('http://bench/')) { if (process.env.DBG) console.log('BENCH', u); reloads += u === 'http://bench/admin/config/control' ? 1 : 0; return r.fulfill({ contentType: 'text/html', body: page0 }); }
      return r.fulfill({ status: 404, body: '' });
    });
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m, o) { this.said.push(m); }, busy() {}, gate() { return true }, statuses() {}, ask() { return Promise.resolve('x.zip'); }, choose() { return Promise.resolve(''); } }; });
    await p.goto('http://bench/admin/config/control');
    for (const f of [tvt, kit, ctl]) await p.addScriptTag({ content: fs.readFileSync(f, 'utf8') });
    await p.waitForTimeout(400);
    // admin-kit.js starts its lists on load: here, after the page, it ran as it was added
    await p.waitForSelector('#cb-wq details[data-wq-sec="needs"] tbody tr', { timeout: 8000 }).catch(() => {});
    const sw = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': no sideways scroll (' + sw + ')', sw <= 0);
    t(W + ': Needs Founder and Active Now open, the rest closed', await p.evaluate(() => ['needs', 'active'].every(k => document.querySelector('[data-wq-sec="' + k + '"]').open) && ['ready', 'backlog', 'done'].every(k => !document.querySelector('[data-wq-sec="' + k + '"]').open)));
    t(W + ': each table read its rows from config/wq (one per section)', ['needs', 'active', 'ready', 'backlog', 'done'].every(k => gets.some(u => u.includes('sec=' + k))));
    t(W + ': the Founder ruling is a row under Needs Founder', ((await p.textContent('[data-wq-sec="needs"] tbody')) || '').includes('#' + ids.founder));
    if (W === 390) t('390: each row is a card (its cells labelled)', await p.evaluate(() => { const td = document.querySelector('[data-wq-sec="needs"] tbody td'); return !!td && getComputedStyle(td.closest('tr')).display === 'block'; }));
    if (shots) await p.screenshot({ path: shots + '/r2-' + W + '.png', fullPage: true });
    // "/" searches the first open section
    await p.click('body', { position: { x: 1, y: 1 } }); await p.keyboard.press('/');
    t(W + ': "/" puts you in the search', await p.evaluate(() => document.activeElement && document.activeElement.classList.contains('ak-q')));
    await p.keyboard.press('Escape'); await p.evaluate(() => document.activeElement && document.activeElement.blur());
    // the Backlog: its money ticket's ⋯ → Assign to a role…: Accounting Manager first
    await p.click('[data-wq-sec="backlog"] > summary'); await p.waitForSelector('[data-wq-sec="backlog"] tbody tr');
    const rowSel = '[data-wq-sec="backlog"] tbody tr:has(td:text-is("#' + ids.money + '"))';
    await p.fill('[data-wq-sec="backlog"] .ak-q', '#' + ids.money); await p.waitForTimeout(700);
    t(W + ': the Backlog\'s search finds the ticket by #id', (await p.$$('[data-wq-sec="backlog"] tbody tr')).length >= 1 && ((await p.textContent('[data-wq-sec="backlog"] tbody')) || '').includes('Bookkeeper ledger totals'));
    const more = await p.$('[data-wq-sec="backlog"] tbody tr .akt-rmb, [data-wq-sec="backlog"] tbody tr [aria-haspopup="menu"]');
    if (more) { await more.click(); const it = await p.$('[data-wq-sec="backlog"] [data-ak-act="assign"]'); if (it) await it.click(); }
    await p.waitForTimeout(200);
    const menu = await p.evaluate(() => { const m = document.querySelector('#cb-wq .wq-am'); return m && !m.hidden ? [...m.querySelectorAll('[data-wq-amsug] button')].map(x => x.textContent) : null; });
    t(W + ': Assign… opens the menu with the Accounting Manager first, then the Project Manager', !!menu && menu[0] === 'Accounting Manager' && menu[1] === 'Project Manager' && menu.length <= 4);
    t(W + ': the menu sits inside the window', await p.evaluate(() => { const r = document.querySelector('#cb-wq .wq-am').getBoundingClientRect(); return r.left >= 0 && r.right <= document.documentElement.clientWidth; }));
    await p.click('#cb-wq [data-wq-amshow]');
    t(W + ': Show all roles lists the rest', await p.evaluate(() => !document.querySelector('#cb-wq [data-wq-amall]').hidden && document.querySelectorAll('#cb-wq [data-wq-amall] button').length >= 1));
    await p.fill('#cb-wq [data-wq-amq]', 'release');
    t(W + ': Find a role narrows the list', await p.evaluate(() => [...document.querySelectorAll('#cb-wq .wq-am [data-wq-role]')].filter(b => !b.hidden).every(b => /release/i.test(b.textContent))));
    await p.keyboard.press('Escape');
    t(W + ': Esc closes it', await p.evaluate(() => document.querySelector('#cb-wq .wq-am').hidden));
    if (more) { await more.click(); const it = await p.$('[data-wq-sec="backlog"] [data-ak-act="assign"]'); if (it) await it.click(); }
    await p.click('#cb-wq .wq-amx');
    t(W + ': × closes it', await p.evaluate(() => document.querySelector('#cb-wq .wq-am').hidden));
    if (more) { await more.click(); const it = await p.$('[data-wq-sec="backlog"] [data-ak-act="assign"]'); if (it) await it.click(); }
    await p.click('#cb-wq h3', { force: true });
    t(W + ': a click outside closes it', await p.evaluate(() => document.querySelector('#cb-wq .wq-am').hidden));
    if (more) { await more.click(); const it = await p.$('[data-wq-sec="backlog"] [data-ak-act="assign"]'); if (it) await it.click(); }
    const n0 = gets.length;
    await p.click('#cb-wq [data-wq-amsug] button:first-child'); await p.waitForTimeout(900);
    const last = posts[posts.length - 1] || {};
    t(W + ': choosing a role posts qassign with "system · Accounting Manager"', last.action === 'qassign' && last.owner === 'system · Accounting Manager' && +last.id === ids.money);
    t(W + ': a toast says the answer', (await p.evaluate(() => TvAsk.said.slice(-1)[0] || '')).includes('answered qassign'));
    t(W + ': every table read its rows again, with the counts, and the page didn\'t reload (' + (gets.length - n0) + ' reads, ' + reloads + ' page load)', gets.length - n0 >= 6 && gets.slice(n0).some(u => u.includes('sec=counts')) && reloads === 1);
    // the row's one button: Take it (the money ticket has nobody yet)
    const take = await p.$('[data-wq-sec="backlog"] tbody button[data-akt-act="take"]');
    if (take) { const before = posts.length; await p.click('[data-wq-sec="backlog"] tbody button[data-akt-act="take"]'); await p.waitForTimeout(700); t(W + ': Take it posts qassign for the row, in place', posts.length === before + 1 && posts[posts.length - 1].action === 'qassign' && !posts[posts.length - 1].owner); }
    else t(W + ': Take it is a row\'s one button', false);
    await p.close();
  }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
})();
