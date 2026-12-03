// the A-fix's presses at 390 and 1280 on the rendered section, the server stubbed (posts recorded, the panel served):
//   node afix-press.js <build>/website/js/admin-control.js <draft id> <folder with press-page.html, press-panel.html> [screens folder]
const { chromium } = require('playwright'); const fs = require('fs');
const [js0, DID, dir, shots] = process.argv.slice(2); const js = fs.readFileSync(js0, 'utf8');
const page0 = fs.readFileSync(dir + '/press-page.html', 'utf8'), panel = fs.readFileSync(dir + '/press-panel.html', 'utf8');
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const W of [390, 1280]) {
    const p = await b.newPage({ viewport: { width: W, height: 900 } }); const posts = [];
    await p.route('**/*', async r => {
      const u = r.request().url();
      if (u.includes('/admin/api/config/control')) { const bd = JSON.parse(r.request().postData()); posts.push(bd);
        return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, id: bd.id || DID, task: bd.action === 'iapprove' ? 99 : undefined, message: 'answered ' + bd.action }) }); }
      if (u.includes('wqdraft=')) return r.fulfill({ contentType: 'text/html', body: panel });
      if (u.startsWith('http://bench/')) return r.fulfill({ contentType: 'text/html', body: page0 });
      return r.fulfill({ status: 404, body: '' });
    });
    await p.addInitScript(() => { window.TvAsk = { said: [], say(m) { this.said.push(m); }, busy() {}, gate() { return true; }, statuses() {} }; });
    await p.goto('http://bench/admin/config/control'); await p.addScriptTag({ content: js });
    const last = () => posts[posts.length - 1] || {};
    t(W + ': the button says Create new ticket', (await p.textContent('[data-wqi=new]')).includes('Create new ticket'));
    await p.click('[data-wqi=new]'); t(W + ': it opens Title, Type and the words', await p.isVisible('[data-wqi-form] [name=title]') && await p.isVisible('[data-wqi-form] [name=words]'));
    t(W + ': no gauge list in it', (await p.$$('[data-wqi-form] [name=gauge]')).length === 0);
    if (shots) await p.screenshot({ path: shots + '/afix-form-' + W + '.png', fullPage: true });
    await p.keyboard.press('Escape'); t(W + ': Esc closes it', await p.isHidden('[data-wqi-form]') && await p.isVisible('[data-wqi=new]'));
    await p.click('[data-wqi=new]'); await p.fill('[data-wqi-form] [name=title]', 'Filter overlaps'); await p.fill('[data-wqi-form] [name=words]', 'It covers the list.');
    await p.click('[data-wqi-form] [type=submit]'); await p.waitForTimeout(200);
    t(W + ': without a Type nothing is sent', posts.length === 0);
    await p.check('[name=intent][value=issue]'); await p.click('[data-wqi-form] [type=submit]');
    await p.waitForSelector('[data-wq-draft]:not([hidden]) [data-wqi-say]');
    t(W + ': Start sends istart with title, type and words', last().action === 'istart' && last().title === 'Filter overlaps' && last().intent === 'issue' && last().words === 'It covers the list.');
    t(W + ': the conversation opens with the thread', await p.isVisible('.wqi-th .wqi-m-pm'));
    if (shots) await p.screenshot({ path: shots + '/afix-' + W + '.png', fullPage: true });
    const sw = await p.evaluate(() => document.documentElement.scrollWidth); t(W + ': no sideways scroll (' + sw + ')', sw <= W);
    await p.fill('[data-wqi-say] [name=words]', 'On the control page.'); await p.click('[data-wqi-say] [type=submit]'); await p.waitForTimeout(200);
    t(W + ': Send posts isay with its id', last().action === 'isay' && String(last().id) === String(DID) && last().words === 'On the control page.');
    await p.click('.wqi-adj summary'); await p.selectOption('[data-wqi-plan] [name=tier]', '3'); await p.click('[data-wqi-plan] [type=submit]'); await p.waitForTimeout(200);
    t(W + ': Adjust saves tier and place together', last().action === 'iedit' && last().tier === '3' && /^area:/.test(last().gauge || ''));
    t(W + ': Approve is greyed for a non-Founder', await p.isDisabled('[data-wqi=approve]'));
    await p.click('[data-wqi=discard]'); await p.waitForTimeout(200); t(W + ': Discard posts idiscard', last().action === 'idiscard');
    await p.focus('[data-wqi-say] [name=words]'); await p.keyboard.press('Escape'); t(W + ': Esc closes the conversation, kept', await p.isHidden('[data-wq-draft]') && await p.isVisible('[data-wqi=new]'));
    await p.click('[data-wqi=open] >> nth=0'); await p.waitForSelector('[data-wq-draft]:not([hidden])'); t(W + ': Open the conversation reopens it', await p.isVisible('.wqi-th'));
    await p.close();
  }
  await b.close(); console.log('\n' + ok + ' passed, ' + bad + ' failed'); process.exit(bad ? 1 : 0);
})();
