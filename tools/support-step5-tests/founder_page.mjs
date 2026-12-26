// #2537 (support queue release 5b): Jason's steps on the ticket page in a real browser at 1280 and 390, read as seen (the pages founder_page.php writes;
// sample data). The server's answers are played by a stand-in fetch: what the page sends is recorded, and founder_page.php shows those bodies are the
// server's own. support-founder-page-test passes when this and founder_page.php pass.
//   node founder_page.mjs <pages dir> [<shots dir>]
import { createRequire } from 'module';
import fs from 'fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, shots] = process.argv.slice(2); let fails = 0, n = 0;
if (!dir || !fs.existsSync(dir + '/jason-review.html')) { console.error('usage: node founder_page.mjs <pages dir from founder_page.php> [<shots dir>]'); process.exit(2); }
const ok = (name, c, got) => { n++; if (!c) fails++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 600) : '')); };
const b = await chromium.launch(); if (shots) fs.mkdirSync(shots, { recursive: true });
/** reply: 'ok' | 'refused' | 'signedout' | 'ours' | 'drop' — how the stand-in server answers the actions post. */
const open = async (w, name, reply = 'ok') => {
  const p = await b.newPage({ viewport: { width: w, height: 900 }, deviceScaleFactor: shots ? 2 : 1 }); p.errs = [];
  p.on('pageerror', e => p.errs.push(String(e)));
  await p.addInitScript((reply) => {
    window.__posts = []; window.TV_ACT_WAIT = 1500;
    const res = (status, j) => Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(j), text: () => Promise.resolve(JSON.stringify(j)) });
    window.fetch = (u, o) => {
      if (!o || !o.body) return res(200, { ok: true, csrf_token: 't', data: { csrf_token: 't' } });
      const body = JSON.parse(o.body); window.__posts.push(body);
      if (body.act !== 'actions') return res(200, { ok: true, data: { message: 'Marked.' } });
      if (reply === 'refused') return res(422, { ok: false, error: { code: 'refused', message: 'That brief isn\u2019t waiting for an answer on this ticket. Reload the page and choose again.' } });
      if (reply === 'signedout') return res(401, { ok: false, error: { code: 'unauthenticated', message: 'Sign in' } });
      if (reply === 'ours') return res(500, null);
      if (reply === 'drop') return new Promise(() => {});
      const a = body.actions[0]; const m = a.type === 'ruling' ? (a.choice === 'change' && a.brief === '0' ? 'Your changes are sent. The CEO revises the brief, and it comes back to you as a new question.' : 'Your answer is recorded.') : 'Done: withdrawn.';
      return res(200, { ok: true, message: m, data: { message: m } });
    };
  }, reply);
  await p.goto('file://' + dir + '/' + name + '.html'); await p.waitForTimeout(120); return p;
};
const posts = p => p.evaluate(() => window.__posts);
const seen = async (p, sel) => p.locator(sel).first().isVisible();
const words = async (p, sel) => ((await p.locator(sel).first().innerText()) || '').replace(/\s+/g, ' ').trim();
const shot = async (p, name, w) => { if (shots) await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: true }); };
for (const w of [1280, 390]) {
  for (const name of fs.readdirSync(dir).filter(f => f.endsWith('.html')).map(f => f.slice(0, -5))) {
    const p = await open(w, name); const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    ok(`${w} ${name}: no sideways scroll, no script error`, over <= 0 && !p.errs.length, [over, p.errs]);
    await shot(p, 'page-' + name, w); await p.close();
  }
  // Review first, then Decide; the mark is sent, quietly
  let p = await open(w, 'jason-review'); const S = '#st-wait [data-fs-one]';
  ok(`${w} Review shows first; Decide and Done are closed; the step is marked as current`, await seen(p, S + ' [data-fs-step=review]') && !(await seen(p, S + ' [data-fs-step=decide]')) && (await p.locator(S + ' .fs-bar [data-fs-go=review]').getAttribute('aria-current')) === 'step');
  ok(`${w} Review reads the question and "Why it's yours"`, /What the CEO asks Approve the draft as the Done-when asks\?/.test(await words(p, S + ' [data-fs-step=review]')) && /Why it's yours: The CEO's brief, task #\d+, asks for your answer/.test(await words(p, S + ' [data-fs-step=review]')), await words(p, S + ' [data-fs-step=review]'));
  ok(`${w} the Review step's top is in view without scrolling (#st-wait lands clear)`, await p.evaluate(() => { const r = document.querySelector('#st-wait .fs-bar').getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight + 2000; }));
  ok(`${w} the question's title is in the brand's UI font, Inter (condition 2)`, /^Inter\b/.test(await p.locator(S + ' h2').evaluate(e => getComputedStyle(e).fontFamily)), await p.locator(S + ' h2').evaluate(e => getComputedStyle(e).fontFamily));
  await shot(p, 'review', w);
  await p.locator(S + ' [data-fs=next]').click(); await p.waitForTimeout(150);
  let ps = await posts(p);
  ok(`${w} Next: decide opens Decide, nothing chosen, and marks Review (brief_mark, his view only)`, await seen(p, S + ' [data-fs-step=decide]') && !(await seen(p, S + ' [data-fs-step=review]')) && (await p.locator(S + ' .fs-ch input:checked').count()) === 0 && ps.length === 1 && ps[0].act === 'brief_mark' && ps[0].step === 'review' && ps[0].line > 0, ps);
  ok(`${w} "See it in Review" sits in the line, with no wide gap (condition 4)`, await p.locator(S + ' [data-fs-step=decide] p.sm').first().evaluate(e => { const lh = parseFloat(getComputedStyle(e).lineHeight) || 20; const b = e.querySelector('.lk').getBoundingClientRect(); return b.height <= lh * 1.6; }));
  await shot(p, 'decide', w);
  await p.locator(S + ' [data-fs=send]').evaluate(e => e.scrollIntoView({ block: 'center' })); await p.locator(S + ' [data-fs=send]').click({ force: true });   // centred: at 390 the phone's bar sits over the page's bottom edge await p.waitForTimeout(150);
  ok(`${w} Send with nothing chosen says why and sends nothing`, (await posts(p)).filter(x => x.act === 'actions').length === 0 && /Choose Approve or Change something first/.test(await p.evaluate(() => document.body.innerText)));
  await p.locator(S + ' .fs-ch input[value=approve]').check(); await p.waitForTimeout(100);
  ok(`${w} Approve chosen: no box to type in; Send is on; Decide is marked`, !(await seen(p, S + ' [data-fs-words]')) && (await p.locator(S + ' [data-fs=send]').getAttribute('aria-disabled')) === null && (await posts(p)).some(x => x.act === 'brief_mark' && x.step === 'decide'));
  await shot(p, 'yes', w);
  await p.locator(S + ' [data-fs=send]').click(); await p.waitForTimeout(400); ps = (await posts(p)).filter(x => x.act === 'actions');
  ok(`${w} one press sends once: the ruling, approve, no words, its brief`, ps.length === 1 && ps[0].one === 1 && JSON.stringify(ps[0].actions) === JSON.stringify([{ type: 'ruling', mine: 1, choice: 'approve', text: '', brief: await p.locator(S).getAttribute('data-brief') }]), ps);
  ok(`${w} Done: the server's words, Done is the current step, Change my answer is offered`, await seen(p, S + ' [data-fs-step=done]') && (await words(p, S + ' [data-fs-said]')) === 'Your answer is recorded.' && (await p.locator(S + ' .fs-bar [data-fs-go=done]').getAttribute('aria-current')) === 'step' && await seen(p, S + ' [data-fs=again-mine]'));
  await shot(p, 'approved', w);
  await p.locator(S + ' [data-fs=again-mine]').click();
  ok(`${w} Change my answer opens Decide again`, await seen(p, S + ' [data-fs-step=decide]'));
  await p.close();
  // Change something on the Tier V question: words required, then sent verbatim
  p = await open(w, 'jason-tier5'); await p.locator(S + ' [data-fs=next]').click(); await p.locator(S + ' .fs-ch input[value=change]').check(); await p.waitForTimeout(100);
  ok(`${w} Change chosen: its box opens, empty; Send says "Write what to change first."`, await seen(p, S + ' [data-fs-words]') && (await p.locator(S + ' [data-fs=send]').getAttribute('data-why')) === 'Write what to change first.');
  await shot(p, 'change', w);
  await p.locator(S + ' textarea').fill('x'.repeat(1600));
  ok(`${w} the box holds 1,500 characters at most, and counts them`, (await p.locator(S + ' textarea').inputValue()).length === 1500 && (await words(p, S + ' [data-fs-cnt]')) === '1,500 of 1,500');
  await p.locator(S + ' textarea').fill('Only photos the customer agreed to, in writing.'); await p.locator(S + ' [data-fs=send]').click(); await p.waitForTimeout(400);
  ps = (await posts(p)).filter(x => x.act === 'actions');
  ok(`${w} changes sent with his words as typed, on the question (brief 0)`, ps.length === 1 && ps[0].actions[0].choice === 'change' && ps[0].actions[0].text === 'Only photos the customer agreed to, in writing.' && ps[0].actions[0].brief === '0', ps);
  ok(`${w} Done says what happens next`, (await words(p, S + ' [data-fs-said]')) === 'Your changes are sent. The CEO revises the brief, and it comes back to you as a new question.');
  await shot(p, 'changes-sent', w); await p.close();
  // failures: refused, signed out, ours, not known; his words stay
  for (const [r, re] of [['refused', /Not done\. Nothing changed\. That brief isn.t waiting/], ['signedout', /You were signed out\. Nothing changed\./], ['ours', /Something failed on our side\. Nothing changed\./], ['drop', /We can.t tell if it was done\. Look now/]]) {
    p = await open(w, 'jason-tier5', r); await p.locator(S + ' [data-fs=next]').click(); await p.locator(S + ' .fs-ch input[value=change]').check(); await p.locator(S + ' textarea').fill('Keep these words'); await p.locator(S + ' [data-fs=send]').click(); await p.waitForTimeout(r === 'drop' ? 1900 : 400);
    const t = await p.evaluate(() => document.body.innerText);
    ok(`${w} ${r}: says so, stays on Decide, his words kept, Done still closed`, re.test(t) && await seen(p, S + ' [data-fs-step=decide]') && (await p.locator(S + ' textarea').inputValue()) === 'Keep these words' && await p.locator(S + ' .fs-bar [data-fs-go=done]').isDisabled(), t.slice(0, 300));
    if (r === 'signedout' || r === 'drop') await shot(p, 'fail-' + r, w); await p.close();
  }
  // a reload after a marked Review opens at Decide
  p = await open(w, 'jason-decide');
  ok(`${w} marked Review: the page opens at Decide`, await seen(p, S + ' [data-fs-step=decide]')); await p.close();
  // two asks: two blocks, each answered alone
  p = await open(w, 'jason-two'); const two = p.locator('#st-wait [data-fs-one]');
  await two.nth(1).locator('[data-fs=next]').click(); await two.nth(1).locator('.fs-ch input[value=approve]').check(); await two.nth(1).locator('[data-fs=send]').click(); await p.waitForTimeout(400);
  ps = (await posts(p)).filter(x => x.act === 'actions');
  ok(`${w} two asks: the second answered alone, naming its own brief; the first is untouched`, (await two.count()) === 2 && ps.length === 1 && ps[0].actions[0].brief === await two.nth(1).getAttribute('data-brief') && await two.nth(0).locator('[data-fs-step=review]').isVisible(), ps);
  await shot(p, 'two', w); await p.close();
  // staff: greyed, with the reason, nothing sent; Jason (#2583: the one who may on the page): Withdraw needs a reason, then sends through the one applier
  p = await open(w, 'staff'); await p.locator('[data-fs-q] summary').click(); await p.locator('[data-fs=withdraw]').click({ force: true }); await p.waitForTimeout(200);
  ok(`${w} staff: Withdraw is greyed and says why; nothing is sent`, (await posts(p)).length === 0 && /Only Jason withdraws a question asked of him, or asks it again, on this page; the CEO and the Project Manager do it through their own tasks/.test(await p.evaluate(() => document.body.innerText)));
  await shot(p, 'staff', w); await p.close();
  p = await open(w, 'pm'); await p.locator('[data-fs-q] summary').click(); await p.locator('[data-fs=withdraw]').click(); await p.waitForTimeout(200);
  ok(`${w} Jason: Withdraw with no reason asks for one, sends nothing`, (await posts(p)).length === 0 && /Say why first: it is kept on the thread/.test(await p.evaluate(() => document.body.innerText)));
  await p.locator('[data-fs-q] .fs-why').fill('Asked twice'); await p.locator('[data-fs=withdraw]').click(); await p.waitForTimeout(300); ps = (await posts(p)).filter(x => x.act === 'actions');
  ok(`${w} … with a reason: one task_withdraw with it`, ps.length === 1 && ps[0].actions[0].type === 'task_withdraw' && ps[0].actions[0].reason === 'Asked twice' && ps[0].actions[0].task_id > 0, ps);
  await p.close();
}
await b.close();
console.log(fails ? `${fails} of ${n} FAILED` : `all ${n} passed (support-founder-page-test, browser half)`); process.exit(fails ? 1 : 0);
