// #2445: the support ticket page while a ticket waits for Jason, in a real browser at 1280 and 390 (the pages founder_wait.php writes; sample data).
//   node founder_wait.mjs <pages dir> [<shots dir>]
import { createRequire } from 'module';
import fs from 'fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, shots] = process.argv.slice(2); let fails = 0, n = 0;
const ok = (name, c, got) => { n++; if (!c) fails++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 500) : '')); };
const b = await chromium.launch(); if (shots) fs.mkdirSync(shots, { recursive: true });
for (const w of [1280, 390]) {
  const open = async (name) => {
    const p = await b.newPage({ viewport: { width: w, height: 900 }, deviceScaleFactor: shots ? 2 : 1 }); p.errs = []; p.posts = [];
    p.on('pageerror', e => p.errs.push(String(e)));
    await p.addInitScript(() => { window.__posts = []; window.fetch = (u, o) => { if (!o || !o.body) return Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true, data: { token: 't', csrf: 't', csrf_token: 't' } }) }); window.__posts.push(JSON.parse(o.body)); return new Promise(() => {}); }; });
    await p.goto('file://' + dir + '/' + name + '.html'); return p;
  };
  const posts = async p => { await p.waitForTimeout(150); return p.evaluate(() => window.__posts); };
  for (const name of fs.readdirSync(dir).filter(f => f.endsWith('.html')).map(f => f.slice(0, -5))) {
    const p = await open(name); const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    ok(`${w} ${name}: no sideways scroll, no script error`, over <= 0 && !p.errs.length, [over, p.errs]);
    if (shots) await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: false }); await p.close();
  }
  for (let i = 0; i < 5; i++) {   // the mockup's check of this message failed once and was never explained
    const p = await open('two-jason'); await p.locator('#st-wait [data-st=ruling]').click(); await p.locator('#rl-text').fill('Yes'); await p.locator('[data-st=rlapply]').click();
    ok(`${w} none chosen (${i + 1}): says so, in view, sends nothing, keeps his words`, await p.locator('#rl-pickno').isVisible() && (await p.locator('#rl-pickno').textContent()) === 'Choose which brief you are answering.' && (await posts(p)).length === 0 && await p.locator('#rl-text').inputValue() === 'Yes' && await p.locator('#rl-pickno').evaluate(e => { const r = e.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight; }));
    if (i === 0 && shots) await p.screenshot({ path: `${shots}/none-chosen-${w}.png` });
    if (i === 0) {
      const id = await p.locator('[name=rl-brief]').nth(1).getAttribute('value'); await p.locator('.pk').nth(1).click(); await p.locator('[data-st=rlapply]').click(); const s = await posts(p);
      ok(`${w} chosen: one request, his own answer, the brief named`, s.length === 1 && s[0].actions[0].type === 'ruling' && s[0].actions[0].mine === 1 && s[0].actions[0].brief === id && s[0].actions[0].text === 'Yes', s);
    }
    await p.close();
  }
  let p = await open('two-jason'); await p.locator('#st-wait [data-st=ruling]').click(); await p.locator('[data-st=rlapply]').click();
  await p.locator('.pk').first().click(); await p.locator('[data-st=rlapply]').click(); ok(`${w} no words: asks for them, sends nothing`, (await p.locator('[data-st-rl]').textContent()) === 'Write your answer first.' && (await posts(p)).length === 0);
  await p.locator('[data-st=rlwhose]').click(); ok(`${w} someone else's words: who, when and why are asked, when is filled in, and it says it isn't his answer`, await p.locator('#rl-by').isVisible() && await p.locator('#rl-onote').isVisible() && !await p.locator('#rl-pick').isVisible() && (await p.locator('#rl-at').inputValue()) !== '');
  await p.locator('#rl-text').fill('It fits'); await p.locator('#rl-by').fill('the CTO'); await p.locator('#rl-why').fill('for the record'); await p.locator('[data-st=rlapply]').click(); let s = await posts(p); ok(`${w} … sent as theirs, never as his`, s.length === 1 && !s[0].actions[0].mine && s[0].actions[0].by === 'the CTO', s); await p.close();
  p = await open('mixed-jason'); await p.locator('#st-wait [data-st=ruling]').click(); await p.locator('#rl-text').fill('No'); await p.locator('[data-st=rlapply]').click(); const said = await p.locator('#rl-pickno').textContent();
  await p.locator('[name=rl-brief][value="0"]').check(); await p.locator('[data-st=rlapply]').click(); s = await posts(p); ok(`${w} a question and a brief: none chosen says so; the question chosen is sent as the question`, said === 'Choose which one you are answering.' && s.length === 1 && s[0].actions[0].brief === '0', [said, s]); await p.close();
  p = await open('two-staff'); ok(`${w} staff: Status greyed, no Record ruling in the box`, await p.locator('#st-status').isDisabled() && await p.locator('#st-wait [data-st=ruling]').count() === 0);
  ok(`${w} staff: the page's own address is a link`, (await p.locator('#st-wait a').getAttribute('href')).endsWith('#st-wait')); await p.close();
  p = await open('tier5-jason'); await p.locator('#st-wait [data-st=ruling]').click(); await p.locator('#rl-text').fill('No'); await p.locator('[data-st=rlapply]').click(); s = await posts(p); ok(`${w} Tier V: one question, nothing to choose`, s.length === 1 && s[0].actions[0].brief === '0' && s[0].actions[0].mine === 1, s); await p.close();
}
await b.close(); console.log(fails ? `${fails} of ${n} FAILED` : `all ${n} passed`); process.exit(fails ? 1 : 0);
