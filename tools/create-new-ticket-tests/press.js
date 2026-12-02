const { chromium } = require('playwright'); const fs = require('fs');
const page0 = fs.readFileSync('/tmp/claude-0/press-page.html', 'utf8'), panel = fs.readFileSync('/tmp/claude-0/press-panel.html', 'utf8'), js = fs.readFileSync(process.argv[2], 'utf8'), DID = process.argv[3];
(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 390, height: 900 } });
  const posts = []; let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  await p.route('**/*', async r => {
    const u = r.request().url();
    if (u.includes('/admin/api/config/control')) { const bd = JSON.parse(r.request().postData()); posts.push(bd);
      return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, id: bd.id || DID, task: bd.action === 'iapprove' ? 99 : undefined, message: 'answered ' + bd.action }) }); }
    if (u.includes('wqdraft=')) return r.fulfill({ contentType: 'text/html', body: panel });
    if (u.startsWith('http://bench/')) return r.fulfill({ contentType: 'text/html', body: page0 });
    return r.fulfill({ status: 404, body: '' });
  });
  await p.addInitScript(() => { window.TvAsk = { said: [], say(m, o) { this.said.push(m); }, busy() {}, gate() { return true; }, statuses() {} }; });
  await p.goto('http://bench/admin/config/control'); await p.addScriptTag({ content: js });
  const last = () => posts[posts.length - 1] || {};
  await p.click('[data-wq=add]'); t('Create new ticket opens the form', await p.isVisible('[data-wq-form]'));
  t('its button says Create new ticket', (await p.textContent('[data-wq=add]')).includes('Create new ticket'));
  await p.check('[name=intent][value=idea]'); await p.fill('[data-wq-form] [name=what]', 'A new thing'); await p.fill('[data-wq-form] [name=why]', 'Because');
  await p.click('[data-wq-form] [type=submit]'); await p.waitForSelector('[data-wq-draft]:not([hidden]) [data-wqi-plan]');
  t('Preview the draft sends idraft with its intent, nothing queued (no qadd)', last().action === 'idraft' && last().intent === 'idea' && !posts.some(x => x.action === 'qadd'));
  t('the draft panel shows, the form hides', await p.isVisible('[data-wqi-plan]') && !(await p.isVisible('[data-wq-form]')));
  await p.fill('[data-wqi-plan] [name=goal]', 'Edited goal'); await p.click('[data-wqi-plan] [type=submit]'); await p.waitForTimeout(150);
  t('Save changes sends iedit with the plan', last().action === 'iedit' && last().goal === 'Edited goal' && 'done_when' in last());
  await p.click('.wqi-box [data-wqi=undo]'); await p.waitForTimeout(150); t('Undo sends iundo', last().action === 'iundo');
  await p.click('.wqi-box [data-wqi=refrm]'); await p.waitForTimeout(150); t('Remove a reference sends irefrm with its ref', last().action === 'irefrm' && !!last().ref);
  await p.click('.wqi-box [data-wqi=approve]'); await p.waitForTimeout(250); t('Approve sends iapprove, the panel shown again after', last().action === 'iapprove' && await p.isVisible('.wqi-box'));
  await p.click('.wqi-box [data-wqi=discard]'); await p.waitForTimeout(250); t('Discard sends idiscard', last().action === 'idiscard');
  await p.click('.wqi-box [data-wqi=words]'); t('Back to the words: the form again, filled from the draft', await p.isVisible('[data-wq-form]') && (await p.inputValue('[data-wq-form] [name=what]')).length > 0 && !(await p.isVisible('.wqi-box')));
  await p.click('[data-wq-form] [type=submit]'); await p.waitForSelector('[data-wq-draft]:not([hidden]) [data-wqi-plan]');
  t('its words sent again rework the same draft (idraft with its id)', last().action === 'idraft' && String(last().id) === String(DID));
  await p.click('.wqi-box [data-wqi=close]'); t('× closes the panel (kept), Create new ticket back', !(await p.isVisible('.wqi-box')) && await p.isVisible('[data-wq=add]'));
  await p.click('.wqi-dl [data-wqi=open] >> nth=0'); await p.waitForSelector('.wqi-box:not([hidden])');
  t('Open the draft from the drafts line shows it', await p.isVisible('.wqi-box'));
  await p.focus('.wqi-box [name=goal]'); await p.keyboard.press('Escape'); t('Esc closes it', !(await p.isVisible('.wqi-box')));
  const sw = await p.evaluate(() => document.documentElement.scrollWidth); t('no sideways scroll at 390 (' + sw + ')', sw <= 390);
  console.log(`\n${ok} passed, ${bad} failed`); await b.close(); process.exit(bad ? 1 : 0);
})();
