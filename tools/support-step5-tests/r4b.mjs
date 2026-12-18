// Support queue step 5, r4b: Respond's composer and the thread's delivery lines in Chromium at 1280 and 390 (r4b.php writes the HTML).
//   node r4b.mjs <out dir> <site root>/website [shots dir]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], site = process.argv[3], shots = process.argv[4] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
// the page's own fetch is answered here: BOUNCE → delivered false, REFUSE → the privacy words, anything else delivered; reloads are counted, not done
const stub = `window.__posts=[];window.fetch=function(u,o){var s=String(u);if(s.indexOf('/api/auth/session.php')>-1)return Promise.resolve({json:function(){return Promise.resolve({csrf_token:'t'})}});
 if(s.indexOf('/api/support.php')>-1){var b=JSON.parse(o.body);window.__posts.push(b);var r;
  if(b.body==='REFUSE')r={ok:false,error:{message:'It has an email address (jo@gmail.com): leave other people\\'s details out of a reply.'}};
  else if(b.body==='BOUNCE')r={ok:true,data:{message:'Not delivered: No email address on the account. Escalated to Urgent IV.',delivered:false}};
  else if(b.act==='inbound')r={ok:true,data:{message:'Recorded on the thread.'}};
  else r={ok:true,data:{message:'Delivered: it is in their Pulse and the email went.',delivered:true}};
  return Promise.resolve({json:function(){return Promise.resolve(r)}});}
 return Promise.reject(new Error('no'));};window.__reload=[];var _st=window.setTimeout;window.setTimeout=function(f,t){if(t===1000||t===2500){window.__reload.push(t);return 0;}return _st.apply(window,arguments);};`;
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix', locale: 'en-US' });
  const open = async (f) => { const p = await ctx.newPage(); let dlg = 0; p.on('dialog', async (d) => { dlg++; await d.dismiss(); }); await p.addInitScript(stub); await p.goto('file://' + dir + '/' + f + '.html'); await p.addScriptTag({ path: site + '/js/tv-ask.js' }); await p.addScriptTag({ path: site + '/js/tv-time.js' }); await p.waitForTimeout(250); p.__dlg = () => dlg; return p; };
  const posts = (p) => p.evaluate(() => window.__posts);
  const sw = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const shot = async (p, name) => { if (shots) { await p.waitForTimeout(350); await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: false }); } };
  const openRespond = async (p) => { if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.waitForTimeout(100); await p.locator('#st-sbar .menu button[data-st=respond]').click(); } else await p.locator('.st-acts [data-st=respond]').click(); await p.waitForTimeout(150); };
  const note = (p, text) => p.locator('.tv-note', { hasText: text }).count();

  let p = await open('r4b-open');
  ok(`${w}: no sideways scroll`, await sw(p));
  ok(`${w}: the composer is closed to begin with`, !(await p.locator('#st-rp').isVisible()));
  ok(`${w}: Respond is enabled (the ticket has a requester account)`, await p.locator(w === 390 ? '#st-sbar .menu button[data-st=respond]' : '.st-acts [data-st=respond]').isEnabled());
  await openRespond(p);
  ok(`${w}: Respond opens the composer with a focused textarea`, (await p.locator('#st-rp').isVisible()) && (await p.evaluate(() => document.activeElement && document.activeElement.id)) === 'rp-body');
  const g = await p.evaluate(() => { const r = document.getElementById('st-rp'), cs = getComputedStyle(r), bg = document.getElementById('st-rpbg'), a = document.querySelector('.st-acts'); const rr = r.getBoundingClientRect(); return { pos: cs.position, bottom: Math.round(rr.bottom), left: Math.round(rr.left), right: Math.round(rr.right), top: Math.round(rr.top), bgShown: getComputedStyle(bg).display !== 'none', actsBottom: a ? Math.round(a.getBoundingClientRect().bottom) : 0, xw: Math.round(document.querySelector('#st-rp .st-x').getBoundingClientRect().width), xh: Math.round(document.querySelector('#st-rp .st-x').getBoundingClientRect().height), iw: innerWidth, ih: innerHeight }; });
  if (w === 1280) ok('1280: the composer is in place under the buttons (not floating), with no backdrop', g.pos !== 'fixed' && g.top >= g.actsBottom - 2 && !g.bgShown, g);
  else ok('390: the composer is a bottom sheet: fixed, full width, its bottom at the screen edge, with a backdrop, and a 44px close button', g.pos === 'fixed' && g.left === 0 && g.right === g.iw && g.bottom === g.ih && g.bgShown && g.xw >= 44 && g.xh >= 44, g);
  ok(`${w}: with the composer open there is still no sideways scroll`, await sw(p));
  await shot(p, 'r4b-composer');
  // empty send
  await p.locator('[data-st=rpsend]').click(); await p.waitForTimeout(100);
  ok(`${w}: Send with nothing written posts nothing and says so`, (await posts(p)).length === 0 && (await p.locator('[data-st-rp]').isVisible()) && (await p.locator('[data-st-rp]').innerText()) === 'Write the reply first.');
  // closes: ×, Esc, Cancel, and on the phone a click on the backdrop; a draft is kept
  await p.locator('#rp-body').fill('A draft I keep');
  await p.locator('#st-rp .st-x').click(); await p.waitForTimeout(80);
  ok(`${w}: × closes it`, !(await p.locator('#st-rp').isVisible()) && !(await p.locator('#st-rpbg').isVisible()));
  await openRespond(p); ok(`${w}: the draft is still there when it opens again`, (await p.locator('#rp-body').inputValue()) === 'A draft I keep');
  await p.keyboard.press('Escape'); await p.waitForTimeout(80);
  ok(`${w}: Esc closes it`, !(await p.locator('#st-rp').isVisible()));
  await openRespond(p); await p.locator('[data-st=rpx]', { hasText: 'Cancel' }).click(); await p.waitForTimeout(80);
  ok(`${w}: Cancel closes it`, !(await p.locator('#st-rp').isVisible()));
  if (w === 390) { await openRespond(p); await p.mouse.click(190, 60); await p.waitForTimeout(100); ok('390: a click outside the sheet (on the backdrop) closes it', !(await p.locator('#st-rp').isVisible())); }
  else { await openRespond(p); await p.locator('.st-top').first().click({ position: { x: 3, y: 3 }, force: true }).catch(() => {}); await p.waitForTimeout(100); ok('1280: a click elsewhere on the page does not throw a draft away (it stays open in place)', await p.locator('#st-rp').isVisible()); }
  // a refusal keeps it open with the words
  await openRespond(p).catch(() => {}); if (!(await p.locator('#st-rp').isVisible())) await openRespond(p);
  await p.locator('#rp-body').fill('REFUSE'); await p.locator('[data-st=rpsend]').click(); await p.waitForTimeout(200);
  const ps = await posts(p);
  ok(`${w}: Send posts act=reply with the body`, ps.length === 1 && ps[0].act === 'reply' && ps[0].body === 'REFUSE', ps);
  ok(`${w}: when the words are refused the privacy reason is shown, the composer stays open with the text, and the page is not reloaded`, (await note(p, 'leave other people')) >= 1 && (await p.locator('#st-rp').isVisible()) && (await p.locator('#rp-body').inputValue()) === 'REFUSE' && (await p.evaluate(() => window.__reload.length)) === 0, [await note(p, 'leave other people'), await p.locator('#st-rp').isVisible(), await p.locator('#rp-body').inputValue(), await p.evaluate(() => window.__reload), await p.locator('.tv-note').allInnerTexts()]);
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  // delivered
  if (!(await p.locator('#st-rp').isVisible())) await openRespond(p);
  await p.locator('#rp-body').fill('Your hours now save.'); await p.locator('[data-st=rpsend]').click(); await p.waitForTimeout(200);
  ok(`${w}: a delivered reply says "Delivered" and reloads the page after 1s (the thread then shows the line)`, (await note(p, 'Delivered: it is in their Pulse')) >= 1 && JSON.stringify(await p.evaluate(() => window.__reload)) === '[1000]', [await p.locator('.tv-note').allInnerTexts(), await p.evaluate(() => window.__reload), (await posts(p)).at(-1)]);
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  // not delivered
  if (!(await p.locator('#st-rp').isVisible())) await openRespond(p);
  await p.locator('#rp-body').fill('BOUNCE'); await p.locator('[data-st=rpsend]').click(); await p.waitForTimeout(200);
  ok(`${w}: a reply that was not delivered says so and what happened, and the page reloads after 2.5s so the thread shows it`, (await note(p, 'Not delivered: No email address')) >= 1 && JSON.stringify(await p.evaluate(() => window.__reload)) === '[1000,2500]');
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  // the requester wrote to us
  if (!(await p.locator('#st-rp').isVisible())) await openRespond(p);
  await p.locator('[data-st=rpmode]').click(); await p.waitForTimeout(80);
  ok(`${w}: "They replied to us" turns the composer into recording what they wrote (title and button change)`, (await p.locator('#rp-title').innerText()) === 'What the requester wrote to us' && (await p.locator('[data-st=rpsend]').innerText()).toLowerCase() === 'record it' && (await p.locator('[data-st=rpmode]').innerText()).toLowerCase() === 'reply to them', [await p.locator('#rp-title').innerText(), await p.locator('[data-st=rpsend]').innerText(), await p.locator('[data-st=rpmode]').innerText()]);
  await p.locator('#rp-body').fill('I am the owner of Sunrise Cafe.'); await p.locator('[data-st=rpsend]').click(); await p.waitForTimeout(200);
  const last = (await posts(p)).at(-1);
  ok(`${w}: Record it posts act=inbound`, last.act === 'inbound' && last.body === 'I am the owner of Sunrise Cafe.', last);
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
  const rb = p.locator(w === 390 ? '#st-sbar .menu button[data-st=respond]' : '.st-acts [data-st=respond]');
  ok(`${w}: a ticket with no account to write to has Respond greyed, with the reason and what to do instead`, (await rb.isDisabled()) && ((await rb.getAttribute('title')) || '').includes('no account to write to') && ((await rb.getAttribute('title')) || '').includes('add a task'), await rb.getAttribute('title'));
  await p.close();
  p = await open('r4b-merged');
  const mb = p.locator(w === 390 ? '#st-sbar .menu button[data-st=respond]' : '.st-acts [data-st=respond]');
  ok(`${w}: a merged ticket has Respond greyed ("merged into another ticket")`, (await mb.isDisabled()) && ((await mb.getAttribute('title')) || '').includes('merged into another ticket'));
  await p.close(); await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
