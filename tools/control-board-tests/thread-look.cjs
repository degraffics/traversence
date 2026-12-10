// tools/control-board-tests/thread-look.cjs: a ticket's Thread (#22) at 390 and 1280 (R7, R17): the section in the ticket's
// side panel, no sideways scroll, the post box at full width with spell check, Post sends qpost with the words and the
// device's zone and says "Posted to the thread." where the thread is; screens saved for the Design reviewer.
//   THREAD_OUT=<folder> php thread.php <live sync-app> <build>   then   node thread-look.cjs <folder> <admin-control.js> [screens folder]
const { chromium } = require('playwright'); const fs = require('fs');
const [dir, js0, shots] = process.argv.slice(2);
const page0 = fs.readFileSync(dir + '/thread-page.html', 'utf8'), answer = fs.readFileSync(dir + '/thread-answer.html', 'utf8'), js = fs.readFileSync(js0, 'utf8');
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [390, 1280]) {
    const p = await b.newPage({ viewport: { width: W, height: 900 } }); const sent = [];
    await p.route('**/*', r => {
      const u = r.request().url();
      if (u.includes('/admin/api/config/control')) { sent.push(JSON.parse(r.request().postData() || '{}')); return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, id: 1, message: 'Posted to the thread.' }) }); }
      if (u.includes('wqtask=')) return r.fulfill({ contentType: 'text/html', body: answer });
      if (u.startsWith('http://bench/')) return r.fulfill({ contentType: 'text/html', body: page0 });
      return r.fulfill({ status: 404, body: '' });
    });
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m) { this.said.push(m); }, busy() {}, gate() { return true; }, statuses() {} }; });
    await p.goto('http://bench/admin/config/control'); await p.addScriptTag({ content: js });
    await p.evaluate(() => { const a = document.getElementById('cb-sp-wq'); a.hidden = false; a.classList.add('open'); a.style.position = 'static'; a.style.transform = 'none'; a.style.width = '100%'; a.style.maxWidth = 'none'; });
    const sw = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    t(W + ': no sideways scroll (' + sw + ')', sw <= 0);
    t(W + ': the Thread section is there with its entries', (await p.$$('[data-wqp-thread] li')).length >= 4);
    const box = await p.$('[data-wqp-tform] textarea');
    t(W + ': the post box has spell check', !!box && (await box.getAttribute('data-spell')) !== null);
    t(W + ': the post box fits its section', await p.evaluate(() => { const ta = document.querySelector('[data-wqp-tform] textarea'), th = document.querySelector('[data-wqp-thread]'); const a = ta.getBoundingClientRect(), c = th.getBoundingClientRect(); return a.width >= c.width * 0.8 && a.right <= window.innerWidth; }));
    t(W + ': each entry wraps inside the thread', await p.evaluate(() => { const th = document.querySelector('[data-wqp-thread]').getBoundingClientRect(); return [...document.querySelectorAll('[data-wqp-thread] .wqp-run')].every(li => li.getBoundingClientRect().right <= th.right + 1 && li.scrollWidth <= li.clientWidth + 1); }));
    if (shots) { await (await p.$('.wqp-h:last-of-type, [data-wqp-thread]')).scrollIntoViewIfNeeded(); await p.screenshot({ path: shots + '/thread-' + W + '.png', fullPage: true }); }
    await box.fill('Looks right on the phone.');
    await p.click('[data-wqp-tform] button[type=submit]');
    await p.waitForFunction(() => window.TvAsk.said.length > 0, null, { timeout: 3000 }).catch(() => {});
    const q = sent.find(x => x.action === 'qpost');
    t(W + ': Post sends qpost with the words', !!q && q.body === 'Looks right on the phone.' && String(q.id) !== '');
    t(W + ': with the device\'s zone', !!q && typeof q.tz === 'string' && q.tz !== '');
    t(W + ': and says it posted', (await p.evaluate(() => window.TvAsk.said)).includes('Posted to the thread.'));
    await p.close();
  }
  for (const k of ['empty', 'closed']) for (const W of [390, 1280]) {   // the other two states, drawn (R7)
    const p = await b.newPage({ viewport: { width: W, height: 900 } }); const html = fs.readFileSync(dir + '/thread-' + k + '.html', 'utf8');
    await p.route('**/*', r => r.request().url().startsWith('http://bench/') ? r.fulfill({ contentType: 'text/html', body: html }) : r.fulfill({ status: 404, body: '' }));
    await p.goto('http://bench/x'); await p.evaluate(() => { const a = document.getElementById('cb-sp-wq'); a.style.position = 'static'; a.style.transform = 'none'; a.style.width = '100%'; a.style.maxWidth = 'none'; });
    const txt = await p.textContent('[data-wqp-thread]');
    t(W + ' ' + k + ': ' + (k === 'empty' ? 'says nothing is in it yet, with the box' : 'keeps its entries, without the box'), k === 'empty' ? txt.includes('Nothing in the thread yet.') && !!(await p.$('[data-wqp-tform]')) : !txt.includes('Nothing') && !(await p.$('[data-wqp-tform]')));
    if (shots) { const el = await p.$('[data-wqp-thread]'); const bx = await el.boundingBox(); await p.screenshot({ path: shots + '/thread-' + k + '-' + W + '.png', clip: { x: 0, y: Math.max(0, bx.y - 60), width: W, height: Math.min(bx.height + 260, 1400) }, fullPage: true }); }
    await p.close();
  }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
})();
