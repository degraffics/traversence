// #2531 (support queue release 7): the browser half of "support-reply-drafts-test". The boxes support-reply-drafts.php writes, pressed in Chromium at
// 1280 and 390 with the site's js/tv-draft.js and js/tv-ask.js. The page's fetch is answered here: words with an address are held (reply_held, as the
// endpoint answers), "DROP" loses the connection, anything else is done. Served over http on 127.0.0.1 (storage is per origin, as on the site).
//   node support-reply-drafts.mjs <out dir> <site root>/website [shots dir]   or   node support-reply-drafts.mjs <site root>/app (writes its own pages)
import { createRequire } from 'module';
import http from 'http';
import fs from 'fs';
import path from 'path';
import os from 'os';
import { spawnSync } from 'child_process';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
let dir = process.argv[2], site = process.argv[3], shots = process.argv[4] || ''; let n = 0, fails = 0;
// the release check names only <site root>/app (donewhen.run_tests): then this test writes its own pages with the .php beside it, into a temporary folder
if (!site && dir && fs.existsSync(path.join(dir, 'lib', 'SupportQueue.php'))) {
  const app = dir; site = path.join(path.dirname(app), 'website'); dir = fs.mkdtempSync(path.join(os.tmpdir(), 'r7-pages-'));
  const php = path.join(path.dirname(new URL(import.meta.url).pathname), 'support-reply-drafts.php');
  const r = spawnSync('php', [php, app, site, dir], { encoding: 'utf8', env: process.env });
  if (r.status !== 0) { console.log((r.stdout || '') + (r.stderr || '')); console.log('FAIL the pages could not be written (support-reply-drafts.php failed)'); process.exit(1); }
}
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const srv = http.createServer((q, r) => {
  const u = decodeURIComponent(q.url.split('?')[0]);
  const f = u.startsWith('/js/') ? path.join(site, u) : path.join(dir, u);
  if (!fs.existsSync(f)) { r.writeHead(404); return r.end(); }
  r.writeHead(200, { 'Content-Type': f.endsWith('.js') ? 'text/javascript' : 'text/html' }); fs.createReadStream(f).pipe(r);
});
await new Promise((res) => srv.listen(0, '127.0.0.1', res));
const base = 'http://127.0.0.1:' + srv.address().port;
const stub = `window.__posts=[];window.fetch=function(u,o){var s=String(u);if(s.indexOf('/api/auth/session.php')>-1)return Promise.resolve({json:function(){return Promise.resolve({csrf_token:'t'})}});
 if(s.indexOf('/api/support.php')>-1){var b=JSON.parse(o.body);window.__posts.push(b);if(b.body==='DROP')return Promise.reject(new Error('offline'));var r;
  if(b.act==='reply'&&/@example\\.com/.test(b.body))r={ok:false,error:{code:'reply_held',message:'Not sent yet: it includes an email address. Remove it, then send.',held:'h'}};
  else if(b.act==='reply'&&b.body==='BOUNCE')r={ok:true,message:'Not delivered: no email address on the account. Escalated.',delivered:false};
  else if(b.act==='reply')r={ok:true,message:'Delivered: In their Pulse; email accepted by the mail server.',delivered:true};
  else if(b.act==='note')r={ok:true,message:'The note is kept. Nothing was sent to anyone.'};
  else r={ok:true,message:'Recorded. The ticket is back in Resolving.'};
  return Promise.resolve({json:function(){return Promise.resolve(r)}});}
 return Promise.reject(new Error('no'));};window.__reload=[];var _st=window.setTimeout;window.setTimeout=function(f,t){if(t===1200||t===2500){window.__reload.push(t);return 0;}return _st.apply(window,arguments);};`;
const HELD = 'Your new hours are saved. Or write to name@example.com.';
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, locale: 'en-US' });
  let dialogs = 0;
  const open = async (f, p) => {
    p = p || await ctx.newPage(); p.on('dialog', async (d) => { dialogs++; await d.dismiss(); });
    await p.addInitScript(stub);
    await p.goto(base + '/' + f + '.html');
    // the page loads js/tv-ask.js in its head (the admin frame does); the boxes load js/tv-draft.js themselves
    await p.waitForTimeout(150); return p;
  };
  const posts = (p) => p.evaluate(() => window.__posts);
  const sw = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const shot = async (p, name) => { if (shots) { await p.waitForTimeout(300); await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: true }); } };
  const store = (p, which) => p.evaluate((k) => { const s = window[k], o = {}; for (let i = 0; i < s.length; i++) { const x = s.key(i); if (x.startsWith('tvd:')) o[x] = s.getItem(x); } return o; }, which);

  // ---- Reply: who will see it, the held reply, edited then sent once -------------------------------------------------------------------------
  let p = await open('r7-member');
  ok(`${w}: both boxes start closed`, !(await p.locator('#st-reply').isVisible()) && !(await p.locator('#st-record').isVisible()));
  await p.click('[data-bx-open=reply]');
  ok(`${w}: Reply opens with who will see it`, (await p.locator('#st-reply .st-see').innerText()).startsWith('Example member will see this, by email and in their account inbox.'));
  ok(`${w}: focus is in Your message`, await p.evaluate(() => document.activeElement.id === 'rpx-body'));
  ok(`${w}: no sideways scroll with Reply open`, await sw(p));
  await p.click('#st-reply [data-bx=send]');
  ok(`${w}: Send with no words says what to do and sends nothing`, (await p.locator('#st-reply [data-bx=note]').innerText()) === 'Write your message first.' && (await posts(p)).length === 0);
  await p.fill('#rpx-body', HELD);
  ok(`${w}: the draft line shows once there are words`, (await p.locator('#st-reply [data-bx=kept]').innerText()).startsWith('Kept until you close this tab.'));
  await p.click('#st-reply [data-bx=send]'); await p.waitForTimeout(150);
  ok(`${w}: a held reply shows the check's words`, (await p.locator('#st-reply [data-bx=held]').innerText()) === 'Not sent yet: it includes an email address. Remove it, then send.');
  ok(`${w}: the words stay in the box, the box stays open`, (await p.inputValue('#rpx-body')) === HELD && await p.locator('#st-reply').isVisible());
  ok(`${w}: Send is off while the words are as held`, (await p.getAttribute('#st-reply [data-bx=send]', 'aria-disabled')) === 'true');
  await shot(p, 'r7-reply-held');
  await p.click('#st-reply [data-bx=send]', { force: true }); await p.waitForTimeout(100);
  ok(`${w}: pressed again unchanged, it sends nothing and says why`, (await posts(p)).length === 1 && (await p.locator('.tv-note', { hasText: 'Change your words first' }).count()) > 0);
  await p.fill('#rpx-body', HELD + ' ');
  ok(`${w}: a space alone is not an edit`, (await p.getAttribute('#st-reply [data-bx=send]', 'aria-disabled')) === 'true');
  await p.fill('#rpx-body', 'Your new hours are saved. Open your listing, choose Hours, and press Update.');
  ok(`${w}: edited, the held line goes and Send is on`, !(await p.locator('#st-reply [data-bx=held]').isVisible()) && (await p.getAttribute('#st-reply [data-bx=send]', 'aria-disabled')) === null);
  await p.click('#st-reply [data-bx=send]'); await p.waitForTimeout(200);
  const ps = await posts(p);
  ok(`${w}: the edited reply is sent once, with its own words`, ps.length === 2 && ps[1].act === 'reply' && ps[1].body.indexOf('@') < 0 && !('force' in ps[1]) && !('held' in ps[1]), ps);
  ok(`${w}: sent, the box closes, its answer is said, and the draft is gone`, !(await p.locator('#st-reply').isVisible()) && (await p.locator('.tv-note', { hasText: 'Delivered' }).count()) > 0 && Object.keys(await store(p, 'sessionStorage')).length === 0);

  ok(`${w}: a delivered reply reloads after 1.2 s`, JSON.stringify(await p.evaluate(() => window.__reload)) === '[1200]', await p.evaluate(() => window.__reload));
  p = await open('r7-member', p); await p.click('[data-bx-open=reply]'); await p.fill('#rpx-body', 'BOUNCE'); await p.click('#st-reply [data-bx=send]'); await p.waitForTimeout(200);
  ok(`${w}: one not delivered says so in red and waits 2.5 s before the reload, so it can be read`, (await p.locator('.tv-note', { hasText: 'Not delivered' }).count()) > 0 && JSON.stringify(await p.evaluate(() => window.__reload)) === '[2500]', await p.evaluate(() => window.__reload));

  // ---- a cut-off answer keeps the words; Esc keeps a draft and says so; a new tab has none ----------------------------------------------------
  p = await open('r7-member', p);
  await p.click('[data-bx-open=reply]'); await p.fill('#rpx-body', 'DROP');
  await p.click('#st-reply [data-bx=send]'); await p.waitForTimeout(150);
  ok(`${w}: a dropped connection says it wasn't sent and keeps the words`, (await p.locator('#st-reply [data-bx=fail]').innerText()).startsWith('Not sent. Example member hasn\'t seen this.') && (await p.inputValue('#rpx-body')) === 'DROP');
  await p.fill('#rpx-body', 'Words for later');
  await p.keyboard.press('Escape');
  ok(`${w}: Esc closes Reply and focus goes back to the button`, !(await p.locator('#st-reply').isVisible()) && await p.evaluate(() => document.activeElement.getAttribute('data-bx-open') === 'reply'));
  await p.click('[data-bx-open=reply]');
  ok(`${w}: reopened, the words are kept and it says so, with Throw it away`, (await p.inputValue('#rpx-body')) === 'Words for later' && await p.locator('#st-reply [data-bx=throw]').isVisible());
  await p.click('#st-reply [data-bx=close] >> nth=0');
  ok(`${w}: × closes it`, !(await p.locator('#st-reply').isVisible()));
  p = await open('r7-member', p);   // the same tab, loaded again
  await p.click('[data-bx-open=reply]');
  ok(`${w}: the same tab, loaded again, brings the reply back`, (await p.inputValue('#rpx-body')) === 'Words for later');
  ok(`${w}: a reply to a member is never on the device past the tab`, Object.keys(await store(p, 'localStorage')).length === 0);
  const q = await open('r7-member');   // a new tab
  await q.click('[data-bx-open=reply]');
  ok(`${w}: a new tab has no reply draft (gone when the tab closes)`, (await q.inputValue('#rpx-body')) === '' && !(await q.locator('#st-reply [data-bx=kept]').isVisible()));
  await q.close();
  await p.click('#st-reply [data-bx=throw]');
  ok(`${w}: Throw it away empties the box and the tab's copy`, (await p.inputValue('#rpx-body')) === '' && Object.keys(await store(p, 'sessionStorage')).length === 0);

  // ---- Record: its own box, who will see it, its fields; on a member's ticket only until the tab closes ---------------------------------------
  await p.keyboard.press('Escape');
  await p.click('[data-bx-open=record]');
  ok(`${w}: Record opens apart from Reply, saying who will see it`, await p.locator('#st-record').isVisible() && !(await p.locator('#st-reply').isVisible()) && (await p.locator('#st-record .st-see').innerText()).startsWith('Only the people who can see this ticket will see this. Nothing is sent to anyone.'));
  await p.click('#st-record [data-bx=send]');
  ok(`${w}: Keep this note asks who said it first`, (await p.locator('#st-record [data-bx=note]').innerText()) === 'Write who said it first.');
  await p.fill('#rcx-who', 'Example member'); await p.click('#st-record [data-bx=send]');
  ok(`${w}: … then where`, (await p.locator('#st-record [data-bx=note]').innerText()) === 'Choose where it was said.');
  await p.selectOption('#rcx-where', 'phone'); await p.fill('#rcx-body', 'It still shows the old hours on my phone.');
  await shot(p, 'r7-record-filled');
  const q2 = await open('r7-member'); await q2.click('[data-bx-open=record]');
  ok(`${w}: Record on a member's ticket: a new tab has none`, (await q2.inputValue('#rcx-body')) === '' && (await q2.inputValue('#rcx-who')) === ''); await q2.close();
  const before = (await posts(p)).length;
  await p.click('#st-record [data-bx=send]'); await p.waitForTimeout(200);
  const pn = (await posts(p)).slice(before);
  ok(`${w}: Keep this note sends act note with who, where and the words`, pn.length === 1 && pn[0].act === 'note' && pn[0].said_by === 'Example member' && pn[0].where === 'phone' && pn[0].body === 'It still shows the old hours on my phone.', pn);
  ok(`${w}: kept, the box closes, says nothing was sent, and the draft is gone`, !(await p.locator('#st-record').isVisible()) && (await p.locator('.tv-note', { hasText: 'Nothing was sent' }).count()) > 0 && Object.keys(await store(p, 'sessionStorage')).length === 0);

  // ---- a staff ticket's Record draft: on the device, this login's only, 7 days, gone on Closed ---------------------------------------------------
  p = await open('r7-staff', p);
  await p.click('[data-bx-open=record]'); await p.fill('#rcx-who', 'Billing'); await p.fill('#rcx-body', 'The charge was refunded.'); await p.waitForTimeout(350);
  const ls = await store(p, 'localStorage');
  ok(`${w}: a staff ticket's Record draft is kept on the device, under this login and box`, Object.keys(ls).length === 1 && /^tvd:12:TRV-[^:]+:record$/.test(Object.keys(ls)[0]), ls);
  ok(`${w}: the draft holds only the box's words (no address, no ticket text)`, !/http|@/.test(Object.values(ls)[0]));
  ok(`${w}: the page's address carries no words`, (await p.evaluate(() => location.href)).indexOf('refunded') < 0);
  let o = await open('r7-staff'); await o.click('[data-bx-open=record]');
  ok(`${w}: the same login in a new tab sees its words again`, (await o.inputValue('#rcx-body')) === 'The charge was refunded.'); await o.close();
  o = await open('r7-staff-other'); await o.click('[data-bx-open=record]');
  ok(`${w}: another login on the device sees no words (signed out, then someone else)`, (await o.inputValue('#rcx-body')) === '' && (await o.inputValue('#rcx-who')) === '' && !(await o.locator('#st-record [data-bx=kept]').isVisible()));
  await o.keyboard.press('Escape'); await o.click('[data-bx-open=reply]');
  ok(`${w}: … nor in its Reply`, (await o.inputValue('#rpx-body')) === ''); await o.close();
  // past 7 days
  await p.evaluate(() => { for (let i = 0; i < localStorage.length; i++) { const k = localStorage.key(i); if (k.startsWith('tvd:')) { const v = JSON.parse(localStorage.getItem(k)); v.at = Date.now() - 7 * 864e5 - 60000; localStorage.setItem(k, JSON.stringify(v)); } } });
  o = await open('r7-staff'); await o.click('[data-bx-open=record]');
  ok(`${w}: a draft past 7 days is gone, from the box and the device`, (await o.inputValue('#rcx-body')) === '' && Object.keys(await store(o, 'localStorage')).length === 0);
  await o.fill('#rcx-who', 'Billing'); await o.fill('#rcx-body', 'Six days old.'); await o.waitForTimeout(350);
  await o.evaluate(() => { for (let i = 0; i < localStorage.length; i++) { const k = localStorage.key(i); if (k.startsWith('tvd:')) { const v = JSON.parse(localStorage.getItem(k)); v.at = Date.now() - 6 * 864e5; localStorage.setItem(k, JSON.stringify(v)); } } });
  await o.close();
  o = await open('r7-staff'); await o.click('[data-bx-open=record]');
  ok(`${w}: one under 7 days stays`, (await o.inputValue('#rcx-body')) === 'Six days old.'); await o.close();
  o = await open('r7-closed');
  ok(`${w}: the ticket's page once Closed takes its drafts off the device`, Object.keys(await store(o, 'localStorage')).length === 0); await o.close();

  // ---- fields that are never kept: a password, a one-time code, a card number, a hidden or data-no-draft field ------------------------------
  o = await open('r7-staff');
  await o.evaluate(() => { const bx = document.getElementById('st-record'), add = (h) => bx.insertAdjacentHTML('beforeend', h);
    add('<input id="pw" type="password">'); add('<input id="otp" autocomplete="one-time-code">'); add('<input id="cc" autocomplete="cc-number">'); add('<input id="cardno" name="card_number">'); add('<input id="nd" data-no-draft>'); });
  await o.evaluate(() => { const bx = document.getElementById('st-record'); window.__d = TvDraft.bind(bx, { login: 12, ticket: 'TRV-SECRET', box: 'record', tab: false }); });
  await o.click('[data-bx-open=record]');
  for (const id of ['pw', 'otp', 'cc', 'cardno', 'nd']) await o.evaluate((i) => { const f = document.getElementById(i); f.value = 'S3cret-' + i; f.dispatchEvent(new Event('input', { bubbles: true })); }, id);
  await o.fill('#rcx-body', 'Words kept beside them.'); await o.waitForTimeout(350); await o.evaluate(() => window.__d.save());
  const sv = JSON.stringify(await store(o, 'localStorage'));
  ok(`${w}: a password, one-time code, card number, hidden or data-no-draft field is never kept; the words beside them are`, sv.indexOf('S3cret') < 0 && sv.indexOf('Words kept beside them.') > -1, sv);
  await o.close();

  // ---- "They replied another way" on a ticket waiting for the member; the phone's backdrop ------------------------------------------------------
  p = await open('r7-waiting', p);
  await p.click('[data-bx-open=replied]');
  ok(`${w}: "They replied another way" is its own box`, await p.locator('#st-replied').isVisible() && !(await p.locator('#st-record').isVisible()));
  await p.fill('#rdx-body', 'They called: it works now.'); const b2 = (await posts(p)).length;
  await p.click('#st-replied [data-bx=send]'); await p.waitForTimeout(200);
  const pi = (await posts(p)).slice(b2);
  ok(`${w}: … it sends act inbound (the ticket goes on)`, pi.length === 1 && pi[0].act === 'inbound' && pi[0].body === 'They called: it works now.', pi);
  if (w === 390) {
    p = await open('r7-member', p); await p.click('[data-bx-open=reply]');
    ok('390: Reply is a sheet over a backdrop', await p.locator('#st-bxbg').isVisible());
    ok('390: no sideways scroll with the sheet open', await sw(p));
    await shot(p, 'r7-reply-open');
    await p.mouse.click(195, 20);
    ok('390: a tap on the backdrop closes it', !(await p.locator('#st-reply').isVisible()) && !(await p.locator('#st-bxbg').isVisible()));
  } else {
    p = await open('r7-member', p); await p.click('[data-bx-open=reply]');
    ok('1280: no backdrop; the box opens in place', !(await p.locator('#st-bxbg').isVisible()));
    await shot(p, 'r7-reply-open');
  }
  ok(`${w}: no browser dialog anywhere`, dialogs === 0, dialogs);
  await ctx.close();
}
await b.close(); srv.close();
console.log(`\n${n} checks, ${fails} failed`);
process.exit(fails ? 1 : 0);
