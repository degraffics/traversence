// Support queue step 5, r4b: Reply (#2531: the box that replaced Respond's composer; Record and "They replied another way" are tested in
// support-reply-drafts.mjs) and the thread's delivery lines in Chromium at 1280 and 390 (r4b.php writes the HTML).
//   node r4b.mjs <out dir> <site root>/website [shots dir]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], site = process.argv[3], shots = process.argv[4] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
// the page's own fetch is answered here: BOUNCE → delivered false, REFUSE → held by the check (reply_held, #2531), anything else delivered; reloads are counted, not done
const stub = `window.__posts=[];window.fetch=function(u,o){var s=String(u);if(s.indexOf('/api/auth/session.php')>-1)return Promise.resolve({json:function(){return Promise.resolve({csrf_token:'t'})}});
 if(s.indexOf('/api/support.php')>-1){var b=JSON.parse(o.body);window.__posts.push(b);var r;
  if(b.body==='REFUSE')r={ok:false,error:{code:'reply_held',message:'Not sent yet: it includes an email address. Remove it, then send.',held:'h'}};
  else if(b.body==='BOUNCE')r={ok:true,data:{message:'Not delivered: No email address on the account. Escalated to Urgent IV.',delivered:false}};
  else if(b.act==='inbound')r={ok:true,data:{message:'Recorded on the thread.'}};
  else r={ok:true,data:{message:'Delivered: it is in their Pulse and the email went.',delivered:true}};
  return Promise.resolve({json:function(){return Promise.resolve(r)}});}
 return Promise.reject(new Error('no'));};window.__reload=[];var _st=window.setTimeout;window.setTimeout=function(f,t){if(t===1000||t===2500||t===1200){window.__reload.push(t);return 0;}return _st.apply(window,arguments);};`;
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix', locale: 'en-US' });
  const open = async (f) => { const p = await ctx.newPage(); let dlg = 0; p.on('dialog', async (d) => { dlg++; await d.dismiss(); }); await p.addInitScript(stub); await p.addInitScript({ path: site + '/js/tv-draft.js' }); await p.goto('file://' + dir + '/' + f + '.html'); await p.addScriptTag({ path: site + '/js/tv-ask.js' }); await p.addScriptTag({ path: site + '/js/tv-time.js' }); await p.waitForTimeout(250); p.__dlg = () => dlg; return p; };
  const posts = (p) => p.evaluate(() => window.__posts);
  const sw = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const shot = async (p, name) => { if (shots) { await p.waitForTimeout(350); await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: false }); } };
  const RB = w === 390 ? '#st-sbar .menu button[data-bx-open=reply]' : '.st-acts [data-bx-open=reply]';
  const openRespond = async (p) => { if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.waitForTimeout(100); } await p.locator(RB).click(); await p.waitForTimeout(150); };
  const note = (p, text) => p.locator('.tv-note', { hasText: text }).count();

  let p = await open('r4b-open');
  ok(`${w}: no sideways scroll`, await sw(p));
  ok(`${w}: the composer is closed to begin with`, !(await p.locator('#st-rp').isVisible()));
  ok(`${w}: Reply is enabled (the ticket has a requester account), and Record what someone said is beside it`, await p.locator(RB).isEnabled() && await p.locator(RB.replace('reply', 'record')).isEnabled());
  ok(`${w}: Respond's old composer is gone`, (await p.locator('#st-rp, [data-st=respond], [data-st=rpmode]').count()) === 0);
  ok(`${w}: "They replied another way" shows only on a ticket waiting for the member (not this one)`, (await p.locator('[data-bx-open=replied]').count()) === 0);
  await openRespond(p);
  ok(`${w}: Reply opens its box with a focused textarea`, (await p.locator('#st-reply').isVisible()) && (await p.evaluate(() => document.activeElement && document.activeElement.id)) === 'rpx-body');
  const g = await p.evaluate(() => { const r = document.getElementById('st-reply'), cs = getComputedStyle(r), bg = document.getElementById('st-bxbg'), x = r.querySelector('.st-x').getBoundingClientRect(); const rr = r.getBoundingClientRect(); return { pos: cs.position, bottom: Math.round(rr.bottom), left: Math.round(rr.left), right: Math.round(rr.right), iw: document.documentElement.clientWidth, ih: window.innerHeight, bgShown: !bg.hidden && getComputedStyle(bg).display !== 'none', xw: Math.round(x.width), xh: Math.round(x.height) }; });
  if (w === 1280) ok('1280: the box is in place (not floating), with no backdrop', g.pos !== 'fixed' && !g.bgShown, g);
  else ok('390: the box is a bottom sheet: fixed, 3px from the edges (R17), its bottom at the screen edge, with a backdrop, and a 36px round close', g.pos === 'fixed' && g.left === 3 && g.right === g.iw - 3 && g.bottom === g.ih && g.bgShown && g.xw >= 36 && g.xh >= 36, g);
  ok(`${w}: with the box open there is still no sideways scroll`, await sw(p));
  await shot(p, 'r4b-composer');
  await p.locator('#st-reply [data-bx=send]').click(); await p.waitForTimeout(100);
  ok(`${w}: Send with nothing written posts nothing and says so`, (await posts(p)).length === 0 && (await p.locator('#st-reply [data-bx=note]').innerText()) === 'Write your message first.');
  // closes: ×, Esc, Cancel, and on the phone a click on the backdrop; a draft is kept
  await p.locator('#rpx-body').fill('A draft I keep');
  await p.locator('#st-reply .st-x').click(); await p.waitForTimeout(80);
  ok(`${w}: × closes it`, !(await p.locator('#st-reply').isVisible()) && !(await p.locator('#st-bxbg').isVisible()));
  await openRespond(p); ok(`${w}: the draft is still there when it opens again, and it says so`, (await p.locator('#rpx-body').inputValue()) === 'A draft I keep' && await p.locator('#st-reply [data-bx=throw]').isVisible());
  await p.keyboard.press('Escape'); await p.waitForTimeout(80);
  ok(`${w}: Esc closes it`, !(await p.locator('#st-reply').isVisible()));
  await openRespond(p); await p.locator('#st-reply [data-bx=close]', { hasText: 'Cancel' }).click(); await p.waitForTimeout(80);
  ok(`${w}: Cancel closes it`, !(await p.locator('#st-reply').isVisible()));
  if (w === 390) { await openRespond(p); await p.mouse.click(190, 60); await p.waitForTimeout(100); ok('390: a click outside the sheet (on the backdrop) closes it', !(await p.locator('#st-reply').isVisible()));
    ok('390: closed, focus goes back to the ⋯ menu it was opened from (its Reply button is folded away)', await p.evaluate(() => { const a = document.activeElement; return !!a && a.tagName === 'SUMMARY' && !!a.closest('#st-sbar') && a.getClientRects().length > 0; })); }
  else { await openRespond(p); await p.locator('.st-top').first().click({ position: { x: 3, y: 3 }, force: true }).catch(() => {}); await p.waitForTimeout(100); ok('1280: a click elsewhere on the page does not throw a draft away (it stays open in place)', await p.locator('#st-reply').isVisible()); }
  // held by the check: kept open with the words, Send off until they change
  if (!(await p.locator('#st-reply').isVisible())) await openRespond(p);
  await p.locator('#rpx-body').fill('REFUSE'); await p.locator('#st-reply [data-bx=send]').click(); await p.waitForTimeout(200);
  const ps = await posts(p);
  ok(`${w}: Send posts act=reply with the body`, ps.length === 1 && ps[0].act === 'reply' && ps[0].body === 'REFUSE', ps);
  ok(`${w}: held words show why, the box stays open with the text, Send is off, and the page is not reloaded`, (await p.locator('#st-reply [data-bx=held]').innerText()) === 'Not sent yet: it includes an email address. Remove it, then send.' && (await p.locator('#st-reply').isVisible()) && (await p.locator('#rpx-body').inputValue()) === 'REFUSE' && (await p.getAttribute('#st-reply [data-bx=send]', 'aria-disabled')) === 'true' && (await p.evaluate(() => window.__reload.length)) === 0);
  // delivered
  await p.locator('#rpx-body').fill('Your hours now save.'); await p.locator('#st-reply [data-bx=send]').click(); await p.waitForTimeout(200);
  ok(`${w}: a delivered reply says "Delivered", closes the box and reloads the page (the thread then shows the line)`, (await note(p, 'Delivered: it is in their Pulse')) >= 1 && !(await p.locator('#st-reply').isVisible()) && JSON.stringify(await p.evaluate(() => window.__reload)) === '[1200]', [await p.locator('.tv-note').allInnerTexts(), await p.evaluate(() => window.__reload)]);
  // not delivered
  await openRespond(p);
  await p.locator('#rpx-body').fill('BOUNCE'); await p.locator('#st-reply [data-bx=send]').click(); await p.waitForTimeout(200);
  ok(`${w}: a reply that was not delivered says so and what happened, and the page reloads so the thread shows it`, (await note(p, 'Not delivered: No email address')) >= 1 && JSON.stringify(await p.evaluate(() => window.__reload)) === '[1200,2500]');
  ok(`${w}: no browser dialog was used`, p.__dlg() === 0);
  await p.close();

  // the thread: delivered, inbound and not-delivered lines
  p = await open('r4b-lines');
  await p.evaluate(() => { document.getElementById('st-thread').open = true; document.getElementById('st-thread').classList.add('all'); });
  const th = await p.locator('#st-thread').innerText();
  ok(`${w}: the thread shows the reply with what is known (In their Pulse; email accepted by the mail server) and the requester's reply`, th.includes('Your hours now save. In their Pulse; email accepted by the mail server.') && th.includes('Thank you, I can see it.') && th.includes('Maria Member'), th);
  ok(`${w}: no sideways scroll with the lines`, await sw(p));
  await p.close();
  p = await open('r4b-bounce');
  await p.evaluate(() => { document.getElementById('st-thread').open = true; document.getElementById('st-thread').classList.add('all'); });
  const tb = await p.locator('#st-thread').innerText();
  ok(`${w}: the thread shows "Not delivered." for a bounced reply and the Escalated move`, tb.includes('Hello Not delivered:') && tb.includes('Escalated'), tb);
  if (w === 1280) await shot(p, 'r4b-bounce');
  await p.close();

  // greyed with a reason
  p = await open('r4b-noacct');
  const rb = p.locator(RB);
  ok(`${w}: a ticket with no account to write to has Reply greyed, with the reason and what to do instead`, (await rb.isDisabled()) && ((await rb.getAttribute('title')) || '').includes('no account to write to') && ((await rb.getAttribute('title')) || '').includes('add a task'), await rb.getAttribute('title'));
  await p.close();
  p = await open('r4b-merged');
  const mb = p.locator(RB);
  ok(`${w}: a merged ticket has Reply greyed ("merged into another ticket")`, (await mb.isDisabled()) && ((await mb.getAttribute('title')) || '').includes('merged into another ticket'));
  await p.close(); await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
