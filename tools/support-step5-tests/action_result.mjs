// #2528 (support queue release 4 of 7): every action ends in a result, in Chromium at 1280 and 390, on the ticket page with its real endpoint.
// Each press: Sending… (the button off and saying why), then Done beside it after the reload, "Not done. Nothing changed." with Try again,
// or, when the answer is cut off, "We can't tell" with Look now; Look now finds it done or "It isn't there", and the action is never done twice.
// Also: a greyed button says why on Enter; an unsaved change says what isn't saved, and leaving asks; a Save meeting someone else's change asks
// theirs or yours; the page says when the ticket changed elsewhere; Restart it on a late step. action_result.php lays out the site first.
//   node action_result.mjs <out dir from action_result.php | <site root>/app> [shots dir]
import { createRequire } from 'module';
import { spawn, execFileSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import os from 'os';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
let dir = process.argv[2]; const shots = process.argv[3] || '';
if (!fs.existsSync(dir + '/ar.json')) {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'ar-'));
  execFileSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'action_result.php'), dir, path.dirname(dir) + '/website', out], { stdio: ['ignore', 'ignore', 'inherit'] });
  dir = out;
}
const cfg = JSON.parse(fs.readFileSync(dir + '/ar.json', 'utf8'));
let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const port = 8500 + Math.floor(Math.random() * 200);
const srv = spawn('php', ['-S', '127.0.0.1:' + port, cfg.root + '/router.php'], { cwd: cfg.root, env: { ...process.env }, stdio: 'ignore' });
await new Promise(r => setTimeout(r, 700));
const base = 'http://127.0.0.1:' + port;
const api = async (body) => (await fetch(base + '/api/support.php', { method: 'POST', headers: { 'Content-Type': 'application/json', Cookie: 'T_ROLE=pm' }, body: JSON.stringify(body) })).json();
const lines = async (id) => (await api({ act: 'stamp', id })).line;
const b = await chromium.launch();
const shot = async (p, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.screenshot({ path: `${shots}/${name}.png`, fullPage: true }); } };
const noScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const settle = async p => { await p.waitForLoadState('load'); await p.waitForLoadState('networkidle').catch(() => {}); };

for (const [w, vp] of [['1280', { width: 1280, height: 900 }], ['390', { width: 390, height: 844 }]]) {
  const ctx = await b.newContext({ viewport: vp });
  await ctx.addCookies([{ name: 'T_ROLE', value: 'pm', url: base }]);
  await ctx.addInitScript(() => { window.TV_ACT_WAIT = 1500; });
  const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  const T = cfg.ticket; const url = base + '/ticket/' + T;
  await p.goto(url); await settle(p);
  const diag = p.locator('[data-st=diag]:visible').first();
  const line = () => p.locator('.tv-act-line:visible').first();

  // 1. the answer cut off: Sending…, then "We can't tell" with Look now; the button stays off and says why; Look now finds it done
  let held = null;
  await p.route('**/api/support.php', async (r) => { const j = r.request().postDataJSON() || {}; if (j.act === 'diagnose') { await r.fetch(); held = r; return; } r.continue(); });
  let l0 = await lines(T);
  await diag.click();
  ok(`${w} sending: the button reads Sending… and is off`, (await diag.textContent()).includes('Sending') && await diag.getAttribute('aria-disabled') === 'true');
  await shot(p, `action-sending-${w}`);
  await p.locator('.tv-act-line.unknown').first().waitFor({ timeout: 5000 });
  const unk = await line().textContent();
  ok(`${w} not known: after the wait, "We can't tell" and Look now`, /We can't tell/.test(unk) && /Look now/.test(unk), unk);
  await shot(p, `action-unknown-${w}`);
  const l1 = await lines(T);
  await diag.click({ force: true });   // pressed again while not known: it says why and sends nothing
  ok(`${w} not known: pressing it again sends nothing (the server has it once)`, (await lines(T)) === l1 && l1 > l0, [l0, l1]);
  if (process.env.AR_DEBUG) { await p.waitForTimeout(500); console.log(await p.evaluate(() => [...document.querySelectorAll('.tv-act-line')].map(x => x.outerHTML).join('\n'))); }
  await Promise.all([p.waitForEvent('load', { timeout: 8000 }), p.locator('.tv-act-line.unknown button', { hasText: 'Look now' }).first().click()]);
  await settle(p); await p.unroute('**/api/support.php');   // the held answer never came back to that page
  const done = await p.locator('.tv-act-line.done').first().textContent().catch(() => '');
  ok(`${w} Look now: it was done; after the reload its answer sits by the button, and it was done once`, /Diagnostic run/.test(done) && (await lines(T)) === l1, done);
  ok(`${w} done: no sideways scroll`, await noScroll(p));
  await shot(p, `action-done-${w}`);

  // 2. the server fails: "Not done. Nothing changed." with Try again, and nothing changed
  await p.route('**/api/support.php', r => (r.request().postDataJSON() || {}).act === 'diagnose' ? r.fulfill({ status: 500, body: 'boom' }) : r.continue());
  l0 = await lines(T);
  await p.locator('[data-st=diag]:visible').first().click();
  await p.locator('.tv-act-line.failed').first().waitFor({ timeout: 5000 });
  const fl = await line().textContent();
  ok(`${w} failed: "Something failed on our side. Nothing changed." with Try again, and nothing changed`, /Nothing changed/.test(fl) && /Try again/.test(fl) && (await lines(T)) === l0, fl);
  await shot(p, `action-failed-${w}`);
  await p.unroute('**/api/support.php');

  // 3. it never arrived: Look now says "It isn't there", and Try again sends it once
  await p.route('**/api/support.php', r => (r.request().postDataJSON() || {}).act === 'diagnose' ? r.abort('connectionreset') : r.continue());
  await p.goto(url); await settle(p); l0 = await lines(T);
  await p.locator('[data-st=diag]:visible').first().click();
  await p.locator('.tv-act-line.unknown').first().waitFor({ timeout: 5000 });
  await p.unroute('**/api/support.php');
  await p.locator('.tv-act-line.unknown button', { hasText: 'Look now' }).first().click();
  await p.locator('.tv-act-line.failed', { hasText: 'It isn' }).first().waitFor({ timeout: 5000 });
  ok(`${w} Look now: "It isn't there: nothing was done", and nothing was`, (await lines(T)) === l0);
  await Promise.all([p.waitForEvent('load', { timeout: 8000 }), p.locator('.tv-act-line.failed button', { hasText: 'Try again' }).first().click()]);
  await settle(p);
  ok(`${w} Try again: done once`, (await lines(T)) === l0 + 2 && await p.locator('.tv-act-line.done').count() >= 1, [l0, await lines(T)]);

  // 4. offline: "Not sent. Your connection dropped. Nothing changed."
  await ctx.setOffline(true); l0 = await lines(T);
  await p.locator('[data-st=diag]:visible').first().click();
  await p.locator('.tv-act-line.failed').first().waitFor({ timeout: 5000 });
  ok(`${w} offline: "Not sent. Your connection dropped. Nothing changed."`, /Not sent\. Your connection dropped\. Nothing changed\./.test(await line().textContent()) && (await lines(T)) === l0);
  await ctx.setOffline(false);

  // 5. a greyed button is in reach of the keyboard and says why
  await p.goto(url); await settle(p);
  const g = p.locator('[data-st=esc]:visible').first();
  if (await g.count() === 0) { await p.locator('details.more:visible summary').first().click(); }
  const gv = p.locator('[data-st=esc]:visible').first();
  await gv.focus(); const focused = await p.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-st'));
  await p.keyboard.press('Enter');
  const why = await p.locator('.tv-note').first().textContent({ timeout: 3000 }).catch(() => '');
  ok(`${w} greyed: Escalate takes the keyboard's place and says why on Enter`, focused === 'esc' && /can't be escalated/.test(why), [focused, why]);
  await shot(p, `t6-greyed-${w}`);

  // 6. an unsaved change: what isn't saved, beside Save; leaving asks
  await p.goto(url); await settle(p);
  const pr = p.locator('[data-f=priority]').first();
  const cur = await pr.inputValue(); const other = cur === '2' ? '3' : '2';
  await pr.selectOption(other);
  const uns = await p.locator('.st-uns:visible').first().textContent().catch(() => '');
  ok(`${w} unsaved: "Not saved yet: Priority" beside Save`, /Not saved yet: Priority/.test(uns), uns);
  await shot(p, `t6-changed-${w}`);
  await p.locator('a[aria-label="Back to the queue"]:visible').first().click();
  const box = p.locator('form.tv-ask'); await box.waitFor({ timeout: 3000 });
  const bt = await box.textContent();
  ok(`${w} leave: it asks, in the site's own box: Save and leave, Leave without saving, Stay`, /Save and leave/.test(bt) && /Leave without saving/.test(bt) && /Stay/.test(bt) && p.url() === url, bt);
  await shot(p, `t6-leave-${w}`);
  await box.locator('label', { hasText: 'Stay' }).click(); await box.locator('button.yes').click();
  ok(`${w} leave: Stay keeps the page and the change`, p.url() === url && await pr.inputValue() === other);

  // 7. someone else changes the same field: theirs or yours, neither wins by itself
  const third = other === '2' ? '1' : '4';
  await api({ act: 'save', id: T, priority: Number(third), reason: 'another login' });
  await p.evaluate(() => window.dispatchEvent(new Event('focus')));
  await p.locator('#st-changed').waitFor({ timeout: 5000 });
  const ch = await p.locator('#st-changed').textContent();
  ok(`${w} changed elsewhere: "This ticket changed at <time>, by <who>." with Show it`, /This ticket changed at .+, by /.test(ch) && /Show it/.test(ch) && await p.locator('#st-changed time[datetime]').count() === 1, ch);
  await shot(p, `t6-changed-by-other-${w}`);
  await p.locator('[data-st=save]:visible').first().click();
  await p.locator('.tv-act-line.failed', { hasText: 'was changed to' }).first().waitFor({ timeout: 5000 });
  const cf = await p.locator('.tv-act-line.failed').first().textContent();
  ok(`${w} conflict: "Priority was changed to … by …; you chose …", Keep theirs and Use mine; nothing saved yet`, /Priority was changed to .+ by .+ You chose .+ Yours isn't saved/.test(cf) && /Keep theirs/.test(cf) && /Use mine/.test(cf), cf);
  await shot(p, `t6-save-conflict-${w}`);
  await Promise.all([p.waitForEvent('load', { timeout: 8000 }), p.locator('.tv-act-line.failed button', { hasText: 'Use mine' }).first().click()]);
  await settle(p);
  ok(`${w} conflict: Use mine saves mine`, await p.locator('[data-f=priority]').first().inputValue() === other);

  // 8. Restart it on a late step
  await p.goto(base + '/ticket/' + cfg.late[w]); await settle(p);
  const rs = p.locator('[data-st=restart]');
  ok(`${w} late: Restart it is offered, and says where the ticket goes back to`, await rs.count() === 1 && /back to Diagnosing/.test(await p.locator('.st-rsl').textContent()));
  await shot(p, `t4-late-${w}`);
  {
    await Promise.all([p.waitForEvent('load', { timeout: 8000 }), rs.click()]); await settle(p);
    const d = await p.locator('.tv-act-line.done').first().textContent().catch(() => '');
    ok(`${w} restart: done, back in Diagnosing; no Restart it is left`, /back in Diagnosing/.test(d) && await p.locator('[data-st=restart]').count() === 0, d);
  }
  // 9. a delivered reply says it was sent, read from the real answer's shape ({ok, message, delivered} at the top, as app/lib/Response.php sends it)
  await p.goto(base + '/ticket/' + cfg.reply); await settle(p);
  if (w === '390') { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar .menu button[data-st=respond]').click(); } else await p.locator('.st-acts [data-st=respond]').click();
  await p.locator('#rp-body').fill('Thanks, it is fixed now.');
  await p.route('**/api/support.php', r => (r.request().postDataJSON() || {}).act === 'reply' ? r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true, message: 'Delivered: it is in their Pulse and the email went.', delivered: true }) }) : r.continue());
  await Promise.all([p.waitForEvent('load', { timeout: 8000 }), p.locator('[data-st=rpsend]').click()]); await settle(p);
  const sent = await p.locator('.tv-act-line.done').first().textContent().catch(() => '');
  ok(`${w} reply: a delivered reply says so ("Delivered: it is in their Pulse…"), never "It could not be sent"`, /Delivered: it is in their Pulse/.test(sent) && !/could not be sent/.test(await p.content()), sent);
  await p.unroute('**/api/support.php');
  ok(`${w} no script errors`, errs.length === 0, errs);
  await ctx.close();
}
await b.close(); srv.kill();
console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
