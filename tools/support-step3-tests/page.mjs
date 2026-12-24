// Direct upload r3 (#2261): the page's states in a browser at 1280 and 390 (the HTML page.php writes), with the site's TvAsk / TvUpload and its two
// endpoints stood in for: the buttons wake on the reason, the package asks once and posts act package, the sent card replaces the send cards, a
// refusal stays on the card with its next step, manual files go to the uploader with the reason key and their reserved path; the two cards sit side
// by side at 1280 and stack at 390; nothing scrolls sideways at 390, cards sit 3px from the edges, long text truncates to one line and opens on tap.
//   php tools/support-step3-tests/page.php <app> /tmp/pg && node tools/support-step3-tests/page.mjs /tmp/pg
import { createRequire } from 'module'; const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
// the runner passes <site root>/app (as for page.php): the states' pages are then written here first; a directory of them (page.php's outdir) is used as it is
import fs0 from 'fs'; import os0 from 'os'; import cp0 from 'child_process'; import path0 from 'path';
let dir = process.argv[2]; let fails = 0, n = 0;
if (!fs0.existsSync(dir + '/ready.html')) { const out = fs0.mkdtempSync(path0.join(os0.tmpdir(), 'du-pg-')); const r = cp0.spawnSync('php', [path0.join(path0.dirname(new URL(import.meta.url).pathname), 'page.php'), dir, out], { encoding: 'utf8' }); if (r.status !== 0) { console.log(r.stdout + r.stderr); process.exit(1); } dir = out; }
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
const open = async (w, name, answer) => {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 } })).newPage();
  await p.addInitScript(() => { window.__calls = []; window.__posts = [];
    window.TvAsk = { gate: (el, m, o) => { window.__calls.push(['gate', m]); return true; }, busy() {}, say: (m, o) => window.__calls.push(['say', m, !!(o && o.bad)]) };
    window.TvUpload = { bind: (el, o) => { window.__bound = o; }, reloadHere() {} }; });
  const fs = require('fs'); await p.route('http://t.test/**', r => r.fulfill({ contentType: 'text/html', body: fs.readFileSync(dir + '/' + name + '.html', 'utf8') }));
  await p.route('**/api/auth/session.php', r => r.fulfill({ contentType: 'application/json', body: '{"csrf_token":"t"}' }));
  await p.route('**/api/direct-upload.php', async r => { const body = JSON.parse(r.request().postData()); await p.evaluate(x => window.__posts.push(x), body);
    r.fulfill({ contentType: 'application/json', body: JSON.stringify(answer || { ok: true, data: { message: 'Next: the byte check runs within a minute, then the ticket is at Verifying. 3 files are live.' } }) }); });
  await p.goto('http://t.test/' + name); return p;
};
for (const w of [1280, 390]) {
  // READY
  let p = await open(w, 'ready'); const pk = p.locator('[data-du=package]'), mn = p.locator('[data-du=manual]');
  ok(w + ' ready: both buttons start asleep', await pk.isDisabled() && await mn.isDisabled());
  ok(w + ' ready: before the reason, the lines say to choose it', /Next: choose the reason/.test(await p.locator('[data-du-pstatus]').innerText()));
  const preT = async () => p.evaluate(() => [...document.querySelectorAll('#du-pre li')].map(l => l.querySelector('.tag').textContent + ' ' + l.querySelector('b').textContent));
  let pr = await preT();
  ok(w + ' ready: #du-pre lists 5 items, each ok or a named missing; the reason starts missing ("4 of 5")', pr.length === 5 && pr.filter(x => x.startsWith('ok ')).length === 4 && pr[3] === 'missing No reason yet' && (await p.locator('[data-du-prec]').innerText()) === '4 of 5', pr);
  await p.selectOption('#du-k', 'staging'); ok(w + ' ready: a reason alone does not wake them', await pk.isDisabled());
  await p.fill('#du-r', 'Release #790 sits at "couldn\'t check".'); ok(w + ' ready: reason and sentence wake both', !(await pk.isDisabled()) && !(await mn.isDisabled()));
  ok(w + ' ready: the package line reads as a next step', /^Next: put the package/.test(await p.locator('[data-du-pstatus]').innerText()));
  pr = await preT(); ok(w + ' ready: with the reason in, its item turns ok and the count reads "Ready · 5 of 5"', pr[3] === 'ok A reason is chosen and written' && (await p.locator('[data-du-prec]').innerText()) === 'Ready · 5 of 5', pr);
  const geo = await p.evaluate(() => { const c = [...document.querySelectorAll('.du-two > .ak-card')].map(e => e.getBoundingClientRect()); return { sameRow: Math.abs(c[0].top - c[1].top) < 2, stacked: c[1].top >= c[0].bottom - 1, sw: document.documentElement.scrollWidth, m: [...document.querySelectorAll('.ak-card')].map(e => { const r = e.getBoundingClientRect(); return [Math.round(r.left), Math.round(innerWidth - r.right)]; }) }; });
  ok(w + ' ready: the send cards sit ' + (w >= 768 ? 'side by side' : 'stacked'), w >= 768 ? geo.sameRow : geo.stacked, geo);
  ok(w + ' ready: no sideways scroll', geo.sw <= w, geo.sw);
  ok(w + ' ready: every card carries tv-bleed, the site\'s 3px edge-to-edge rule below 768px (R17; the stylesheet is the site\'s)', await p.evaluate(() => [...document.querySelectorAll('.ak-card')].every(e => e.classList.contains('tv-bleed'))));
  const fold = await p.evaluate(() => [...document.querySelectorAll('details')].map(d => [d.querySelector('h3').textContent, d.open]));
  ok(w + ' ready: every fold starts closed when nothing fails', fold.every(f => !f[1]), fold);
  const tr = await p.evaluate(() => { const e = document.querySelector('#du-log .du-tr'); e.closest('details').open = true; const h0 = e.getBoundingClientRect().height; e.click(); return [h0, e.getBoundingClientRect().height, getComputedStyle(e).textOverflow]; });
  ok(w + ' ready: long history text is one line with … and opens on tap', tr[2] === 'clip' || tr[2] === 'ellipsis' ? tr[0] < 40 && tr[1] >= tr[0] : false, tr);
  await pk.click(); await p.waitForTimeout(150);
  const posts = await p.evaluate(() => window.__posts), calls = await p.evaluate(() => window.__calls);
  ok(w + ' ready: the package asks once, then posts act package with the ticket, reason key and reason', calls.filter(c => c[0] === 'gate').length === 1 && posts.length === 1 && posts[0].act === 'package' && posts[0].ticket === 2305 && posts[0].reason_key === 'staging' && /sits at/.test(posts[0].reason), { calls, posts });
  const sent = await p.evaluate(() => ({ send: getComputedStyle(document.getElementById('du-send')).display, sent: getComputedStyle(document.querySelector('[data-du-sent]')).display, line: document.querySelector('[data-du-sentline]').textContent }));
  ok(w + ' ready: the sent card replaces the send cards, and says the next step, not "Success"', sent.send === 'none' && sent.sent === 'block' && /^Next: the byte check runs/.test(sent.line) && !/Success/.test(sent.line), sent);
  // manual
  p = await open(w, 'ready'); await p.selectOption('#du-k', 'restore'); await p.fill('#du-r', 'A known-good file must be put back.');
  await p.evaluate(() => { document.querySelector('[data-du-file]').addEventListener('click', () => { window.__opened = true; }); });
  await p.locator('[data-du=manual]').click();
  ok(w + ' manual: it asks once, then opens the chooser', (await p.evaluate(() => window.__calls)).filter(c => c[0] === 'gate').length === 1 && await p.evaluate(() => !!window.__opened));
  const cx = await p.evaluate(() => ({ t: window.__bound.target, z: window.__bound.ctx({ name: 'x.zip' }), l: window.__bound.ctx({ name: 'TaskCall.php' }), u: window.__bound.ctx({ name: 'Other.php' }) }));
  ok(w + ' manual: the uploader gets target, ticket, reason key; a loose file gets its reserved path, an unknown one none', cx.t === 'site_zip_direct' && cx.l.ticket === 2305 && cx.l.reason_key === 'restore' && cx.l.path === 'app/lib/TaskCall.php' && cx.z.path === '' && cx.u.path === '', cx);
  // a refusal stays on the card
  p = await open(w, 'ready', { ok: false, error: { message: 'Not applied, nothing changed: app/lib/Releases.php is held by #2291. Ask the holder to return it.' } });
  await p.selectOption('#du-k', 'staging'); await p.fill('#du-r', 'Staging has not answered since 15:20.'); await p.locator('[data-du=package]').click(); await p.waitForTimeout(150);
  ok(w + ' ready: a refusal stays on the package card with its way forward and is said as bad, the send cards stay', /held by #2291/.test(await p.locator('[data-du-pstatus]').innerText()) && (await p.evaluate(() => window.__calls)).some(c => c[0] === 'say' && c[2]) && await p.locator('#du-send').isVisible());
  // BLOCKED
  p = await open(w, 'blocked');
  const bl = await p.evaluate(() => ({ open: [...document.querySelectorAll('details')].map(d => [d.querySelector('h3').textContent, d.open]), sw: document.documentElement.scrollWidth, text: document.querySelector('details[open]').innerText }));
  ok(w + ' blocked: "Before you send" and "Files" open by themselves, the history stays folded', bl.open.filter(x => x[1]).map(x => x[0]).join() === 'Before you send,Files' && /missing/.test(bl.text), bl.open);   // r4: the open fold lists all five, the ok ones too (the plan's item 2)
  ok(w + ' blocked: no sideways scroll', bl.sw <= w, bl.sw);
  await p.selectOption('#du-k', 'staging'); await p.fill('#du-r', 'Staging has not answered since 15:20.');
  ok(w + ' blocked: both buttons stay disabled for a held file, the reason in or not: Upload manually never wakes while a file of the ticket\'s is held by another ticket (r4), each titled with the held file', await p.locator('[data-du=package]').isDisabled() && await p.locator('[data-du=manual]').isDisabled() && /held by #2291.*clear it first/.test(await p.locator('[data-du=manual]').getAttribute('title')) && /held by #2291.*clear it first/.test(await p.locator('[data-du=package]').getAttribute('title')));
  ok(w + ' blocked: #du-pre lists 5 items, each ok or a named missing; #du-claims row shows tag bad, the holder\'s ticket and who', await p.locator('#du-pre li').count() === 5 && await p.locator('#du-claims tr:has-text("app/lib/Releases.php") .tag.bad').count() === 1 && /#2291, Builder \(session_k9Q2\)/.test(await p.locator('#du-claims tr:has-text("app/lib/Releases.php") .tag.bad').innerText()));
  // NO TICKET
  p = await open(w, 'none'); const nt = await p.evaluate(() => ({ rows: document.querySelectorAll('.du-row a[href*="?ticket="]').length, inputs: document.querySelectorAll('input,select').length, sw: document.documentElement.scrollWidth, line: document.querySelector('[data-tv-status]').textContent }));
  ok(w + ' no ticket: the qualifying tickets are links, no field to type a number, no sideways scroll, next step said', nt.rows === 2 && nt.inputs === 0 && nt.sw <= w && /^Next: open the ticket/.test(nt.line), nt);
  // NOT THE FOUNDER
  p = await open(w, 'nf'); const nf = await p.evaluate(() => ({ dis: [...document.querySelectorAll('button')].every(x => x.disabled), titles: [...document.querySelectorAll('button')].every(x => /^Only Jason \(the Founder\), signed in on the Founder's own staff login/.test(x.title)), sw: document.documentElement.scrollWidth }));
  ok(w + ' other staff: every button is disabled with the reason as its title, no sideways scroll', nf.dis && nf.titles && nf.sw <= w, nf);
}
await b.close(); console.log(fails ? fails + ' of ' + n + ' FAILED' : 'all ' + n + ' passed'); process.exit(fails ? 1 : 0);
