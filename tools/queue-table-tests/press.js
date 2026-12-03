// The Work queue table's presses at 390 and 1280 (#186; design/work-queue-table revision 2): the page from table.php, its
// folds filled from config/wq (serve.php on the bench), the control API stubbed (posts recorded; one assign made to fail).
// No sideways scroll; two folds open and the others closed (remembered in this browser); rows drawn as the mockup (status,
// ID, title and its sub-line, stage, the pill with "· PM", area, the age with its exact moment, one button and ⋯) and as
// cards on a phone with the stage and age kept together; "/" puts you in the one search, which reads every fold again;
// Filters' tags with × and the count; the Assign menu (the area's roles first, the current one marked, an executive greyed
// with its reason, Show all 36 roles, ×, Esc, a click outside); assigning posts qassign, the answer shows in the corner
// with Undo (which posts the Undo); a failed assign says nothing changed, with Try again; Request session posts to config/wq.
//   node press.js <bench root> <folder with wq-page.html, ids.json> <admin-control.js> [screens folder]
const { chromium } = require('playwright'); const fs = require('fs'); const { execFileSync } = require('child_process'); const path = require('path');
const [S, dir, ctl, shots] = process.argv.slice(2);
const page0 = fs.readFileSync(dir + '/wq-page.html', 'utf8'), ids = JSON.parse(fs.readFileSync(dir + '/ids.json', 'utf8'));
const serve = qs => execFileSync('php', [path.join(__dirname, 'serve.php'), S, qs], { encoding: 'utf8' });
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [390, 1280]) {
    const ctx = await b.newContext({ viewport: { width: W, height: 900 } }); const p = await ctx.newPage();
    const posts = [], gets = []; let failNext = false;
    await p.route('**/*', async r => {
      const u = r.request().url();
      if (u.includes('/admin/api/config/wq')) {
        if (r.request().method() === 'POST') { const bd = JSON.parse(r.request().postData() || '{}'); posts.push(bd); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, message: 'answered ' + bd.act }) }); }
        gets.push(u); return r.fulfill({ contentType: 'application/json', body: serve(u.split('?')[1] || '') });
      }
      if (u.includes('/admin/api/config/control')) { const bd = JSON.parse(r.request().postData() || '{}'); posts.push(bd);
        if (failNext) { failNext = false; return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: false, error: { message: 'the site didn\'t answer.' } }) }); }
        return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, id: bd.id, message: 'answered ' + bd.action + (bd.owner ? ' to ' + bd.owner : '') }) }); }
      if (u.startsWith('http://bench/')) return r.fulfill({ contentType: 'text/html', body: page0 });
      return r.fulfill({ status: 404, body: '' });
    });
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m, o) { this.said.push([m, !!(o && o.bad)]); const d = document.createElement('div'); d.className = 'tv-note'; d.textContent = m; const a = o && o.anchor; if (a && a.parentNode) a.parentNode.insertBefore(d, a.nextSibling); else document.body.appendChild(d); return d; },
      busy() {}, gate() { return true }, statuses() {}, ask() { return Promise.resolve('x.zip'); }, choose() { return Promise.resolve(''); } };
      window.TvTime = { fmt(iso) { return 'EXACT ' + iso; }, paint() {} }; });
    await p.goto('http://bench/admin/config/control');
    await p.addScriptTag({ content: fs.readFileSync(ctl, 'utf8') });
    await p.waitForSelector('#cb-wq details[data-wq-sec="needs"] tbody tr', { timeout: 10000 }).catch(() => {});
    await p.waitForTimeout(300);
    const sw = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': no sideways scroll (' + sw + ')', sw <= 0);
    t(W + ': Needs Founder and Active now open, the rest closed', await p.evaluate(() => ['needs', 'active'].every(k => document.querySelector('[data-wq-sec="' + k + '"]').open) && ['ready', 'backlog', 'done'].every(k => !document.querySelector('[data-wq-sec="' + k + '"]').open)));
    t(W + ': only the open folds read their rows (and the counts)', ['needs', 'active', 'counts'].every(k => gets.some(u => u.includes('sec=' + k))) && !gets.some(u => u.includes('sec=backlog')));
    const fr = await p.evaluate(id => { const tr = document.querySelector('[data-wq-sec="needs"] tr[data-wqt-id="' + id + '"]'); if (!tr) return null;
      return { st: tr.querySelector('.wq-st').textContent, pill: tr.querySelector('.wq-c-ro .wq-pill').textContent, btn: tr.querySelector('.wq-c-act .wq-b1').textContent, fill: tr.querySelector('.wq-b1').classList.contains('fill'), age: tr.querySelector('.wq-age').title }; }, ids.founder);
    t(W + ': the Founder ruling: "Your ruling", the Founder\'s pill "· PM", Decide filled (one per view), the age\'s exact moment on hover', fr && fr.st === 'Your ruling' && fr.pill.includes('Founder') && fr.pill.includes('· PM') && fr.btn === 'Decide' && fr.fill && fr.age.startsWith('EXACT '));
    t(W + ': one filled button in view', await p.evaluate(() => document.querySelectorAll('#cb-wq .wq-b1.fill').length === 1));
    const ar = await p.evaluate(id => { const tr = document.querySelector('[data-wq-sec="active"] tr[data-wqt-id="' + id + '"]'); const a = tr && tr.querySelector('.wq-ss a'); return a ? { href: a.href, tgt: a.target } : null; }, ids.active);
    t(W + ': the session working it is a link to that session, opening in the browser', ar && ar.href === 'https://claude.ai/code/session_01CXLi5jFMGtQ3afM6jcjgh3' && ar.tgt === '_blank');
    if (W === 390) {
      t('390: each row is a card (no table header), the ID by its status', await p.evaluate(() => { const th = document.querySelector('[data-wq-sec="needs"] thead'); const ip = document.querySelector('[data-wq-sec="needs"] .wq-id-p'); return getComputedStyle(th).display === 'none' && getComputedStyle(ip).display !== 'none'; }));
      t('390: the stage and the age stay together on one line (the nit at 390)', await p.evaluate(() => [...document.querySelectorAll('#cb-wq .wq-cm')].every(c => getComputedStyle(c).display !== 'none' && c.getClientRects().length === 1)));
      t('390: Filters keeps its word', ((await p.textContent('[data-wq-flt]')) || '').includes('Filters'));
    } else t('1280: a table with the mockup\'s columns', (await p.evaluate(() => [...document.querySelectorAll('[data-wq-sec="needs"] thead th')].map(x => x.textContent).join('|'))) === 'Status|ID|Title|Stage|Assigned role|Area|Waiting for|Next action');
    if (shots) await p.screenshot({ path: shots + '/r2-' + W + '.png', fullPage: true });
    // "/" puts you in the one search; typing reads the open folds again with it
    await p.click('h3', { position: { x: 1, y: 1 } }).catch(() => {}); await p.keyboard.press('/');
    t(W + ': "/" puts you in the search', await p.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-wq-q')));
    const g0 = gets.length; await p.keyboard.type('pricing'); await p.waitForTimeout(700);
    t(W + ': the search reads the open folds again with it, and shows as a tag with ×', gets.slice(g0).some(u => u.includes('q=pricing') && u.includes('sec=needs')) && ((await p.textContent('[data-wq-tags]')) || '').includes('Search: pricing'));
    await p.click('[data-wqt-untag="q"]'); await p.waitForTimeout(500);
    // Filters: Area Money → a tag, the count line follows
    await p.click('[data-wq-flt]'); t(W + ': Filters opens, each value with its count', await p.evaluate(() => { const l = document.querySelector('[data-wq-flist]'); return !l.hidden && /\d/.test(l.querySelector('[data-wqt-f="area"] i').textContent); }));
    const g1 = gets.length; await p.click('[data-wqt-f="area"][data-v="money"]'); await p.waitForTimeout(500);
    t(W + ': a filter reads the folds again and shows its tag; the Filters badge counts it', gets.slice(g1).some(u => u.includes('area=money')) && ((await p.textContent('[data-wq-tags]')) || '').includes('Area: Money') && (await p.textContent('[data-wq-fcount]')) === '1');
    await p.keyboard.press('Escape'); t(W + ': Esc closes Filters', await p.evaluate(() => document.querySelector('[data-wq-flist]').hidden));
    await p.click('[data-wqt-untag="area"]'); await p.waitForTimeout(500);
    // the Backlog opens on a press, remembered; its money ticket's ⋯ → Assign to a role…
    await p.click('[data-wq-sec="backlog"] > summary'); await p.waitForSelector('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"]', { timeout: 8000 }).catch(() => {});
    t(W + ': opening Backlog reads its rows and is remembered in this browser', await p.evaluate(() => { try { return JSON.parse(localStorage.getItem('tv-wq-open')).backlog === true; } catch (x) { return false; } }));
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] [data-wqt-more]');
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] .wq-mm [data-wqt-act="assign"]');
    const menu = await p.evaluate(() => { const m = document.querySelector('.wq-am'); return { open: !m.hidden, sug: [...m.querySelectorAll('[data-wq-amsug] [data-wq-role]')].map(x => x.getAttribute('data-wq-role')), cur: (m.querySelector('[data-wq-amsug] .hi small') || {}).textContent,
      cfo: m.querySelector('[data-wq-role="CFO"]') && m.querySelector('[data-wq-role="CFO"]').disabled, why: (m.querySelector('[data-wq-role="CFO"] + .why') || {}).textContent, all: m.querySelector('[data-wq-amshow]').textContent,
      r: m.getBoundingClientRect().right, l: m.getBoundingClientRect().left, b: m.getBoundingClientRect().bottom, W: document.documentElement.clientWidth, H: window.innerHeight }; });
    t(W + ': Assign: Accounting Manager (current), Project Manager, Finance, Tax & Billing Ops, CFO', menu.open && menu.sug.join('|') === 'Accounting Manager|Project Manager|Finance, Tax & Billing Ops|CFO' && menu.cur === 'current');
    t(W + ': the CFO greyed with its reason', menu.cfo && menu.why === 'Only the CEO assigns an executive (0180 §5)');
    t(W + ': "Show all 36 roles ▸"', menu.all === 'Show all 36 roles ▸');
    t(W + ': the menu wholly inside the window' + (W === 390 ? ' (a sheet from the bottom)' : ''), menu.l >= 0 && menu.r <= menu.W && (W !== 390 || Math.abs(menu.b - menu.H) < 2));
    await p.keyboard.press('Escape'); t(W + ': Esc closes it', await p.evaluate(() => document.querySelector('.wq-am').hidden));
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] [data-wqt-more]');
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] .wq-mm [data-wqt-act="assign"]');
    await p.click('.wq-am [data-wq-amshow]'); t(W + ': Show all lists the other roles', await p.evaluate(() => document.querySelectorAll('[data-wq-amall] [data-wq-role]').length === 32));
    await p.click('h3', { position: { x: 1, y: 1 } }).catch(() => {}); t(W + ': a click outside closes it', await p.evaluate(() => document.querySelector('.wq-am').hidden));
    // assign: qassign with the role; the answer in the corner with Undo; Undo posts its Undo
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] [data-wqt-more]');
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] .wq-mm [data-wqt-act="assign"]');
    const n0 = posts.length, g2 = gets.length; await p.click('.wq-am [data-wq-role="Project Manager"]'); await p.waitForTimeout(700);
    const as = posts.slice(n0).find(x => x.action === 'qassign');
    t(W + ': assigning posts qassign with the role, and the rows are read again in place', as && as.owner === 'system · Project Manager' && +as.id === ids.money && gets.slice(g2).some(u => u.includes('sec=backlog')));
    const toast = await p.evaluate(() => { const n = document.querySelector('.wq-toast .tv-note'); return n ? { text: n.textContent, undo: !!n.querySelector('.wq-tu') } : null; });
    t(W + ': the answer in the corner: "#N assigned to Project Manager. The row is updated." with Undo', toast && toast.text.includes('assigned to Project Manager. The row is updated.') && toast.undo);
    const n1 = posts.length; await p.click('.wq-toast .wq-tu'); await p.waitForTimeout(500);
    const un = posts.slice(n1).find(x => x.act === 'unassign');
    t(W + ': Undo posts its Undo (back to the owner it had)', un && +un.id === ids.money && un.input.now === 'system · Project Manager');
    // a failed assign: nothing changed, Try again
    failNext = true; await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] [data-wqt-more]');
    await p.click('[data-wq-sec="backlog"] tr[data-wqt-id="' + ids.money + '"] .wq-mm [data-wqt-act="assign"]');
    await p.click('.wq-am [data-wq-role="Accounting Manager"]'); await p.waitForTimeout(500);
    const fl = await p.evaluate(() => { const n = [...document.querySelectorAll('.wq-toast .tv-note')].find(x => x.textContent.includes('wasn\'t assigned')); return n ? { text: n.textContent, again: (n.querySelector('.wq-tu') || {}).textContent } : null; });
    t(W + ': a failed assign: "wasn\'t assigned … Nothing changed on the row." with Try again, said as a problem', fl && fl.text.includes('wasn\'t assigned') && fl.text.includes('Nothing changed on the row.') && fl.again === 'Try again' && (await p.evaluate(() => TvAsk.said.some(s => s[1]))));
    const n2 = posts.length; await p.evaluate(() => [...document.querySelectorAll('.wq-toast .tv-note')].find(x => x.textContent.includes('wasn\'t assigned')).querySelector('.wq-tu').click()); await p.waitForTimeout(500);
    t(W + ': Try again sends it again', posts.slice(n2).some(x => x.action === 'qassign' && x.owner === 'system · Accounting Manager'));
    // Ready to run: Request session posts to config/wq
    await p.click('[data-wq-sec="ready"] > summary'); await p.waitForSelector('[data-wq-sec="ready"] tr[data-wqt-id="' + ids.ready + '"]', { timeout: 8000 }).catch(() => {});
    const n3 = posts.length; await p.click('[data-wq-sec="ready"] tr[data-wqt-id="' + ids.ready + '"] .wq-c-act .wq-b1'); await p.waitForTimeout(500);
    t(W + ': Request session asks through config/wq (act: request)', posts.slice(n3).some(x => x.action === 'act' && x.act === 'request' && +x.id === ids.ready));
    const sw2 = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': still no sideways scroll with every fold open (' + sw2 + ')', sw2 <= 0);
    if (shots) await p.screenshot({ path: shots + '/r2-open-' + W + '.png', fullPage: true });
    await ctx.close();
  }
  await b.close(); console.log('\n' + ok + ' passed, ' + bad + ' failed'); process.exit(bad ? 1 : 0);
})();
