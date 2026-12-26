// #2527: the ticket page's line script (tv_support_line_script) in a browser, on a fake clock and a fake API (Release & QA's harness, findings 2 and 11):
// one standing request for every ticket on the page, 60 s idle, 15 s while a wheel shows, none while the tab is hidden, at once when it shows again,
// backing off after errors, the CSRF token asked once, no browser dialog (R24), and the line and wheel redrawn from the answer.
//   node one_line.mjs <out dir of one_line.php>      (reads its ticket-running.html)
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'fs';
import { execFileSync } from 'child_process'; import path from 'path'; import os from 'os';
// given one_line.php's out dir, read its page; given the site's app (as the release check does), make the page first with one_line.php
let dir = process.argv[2] || '';
if (!fs.existsSync(dir + '/ticket-running.html')) { const out = fs.mkdtempSync(path.join(os.tmpdir(), 'olm-')); execFileSync('php', [path.join(path.dirname(new URL(import.meta.url).pathname), 'one_line.php'), dir, path.join(path.dirname(dir), 'website'), out], { stdio: 'ignore' }); dir = out; }
const html = fs.readFileSync(dir + '/ticket-running.html', 'utf8');
let fails = 0, n = 0; const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 400) : '')); if (!c) fails++; };
const b = await chromium.launch(); const p = await b.newPage(); const dialogs = []; p.on('dialog', d => { dialogs.push(d.type()); d.dismiss(); });
let mode = 'ok', running = true, bodies = [], tokens = 0, asks = [];
await p.clock.install({ time: 0 });
await p.route('**/*', async r => {
  const u = new URL(r.request().url());
  if (u.pathname === '/') return r.fulfill({ contentType: 'text/html', body: html });
  if (u.pathname === '/api/auth/session.php') { tokens++; return r.fulfill({ contentType: 'application/json', body: '{"csrf_token":"T"}' }); }
  if (u.pathname === '/api/support.php') {
    const body = JSON.parse(r.request().postData() || '{}'); bodies.push({ body, tok: r.request().headers()['x-csrf-token'] }); asks.push(await p.evaluate(() => Date.now()));
    if (mode === 'err') return r.fulfill({ status: 500, body: 'x' });
    const st = {}; for (const id of body.ids) st[id] = { kind: running ? 'running' : 'idle', line: running ? 'Running now: <img src=x onerror=alert(1)>' : 'No task is open: it has no tasks', over: '', late: 'Late by 7 days', running, count: '2 of 2 tasks done' };
    return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, standing: st }) });
  }
  return r.fulfill({ status: 404, body: '' });
});
await p.goto('http://ol.test/');
const adv = async s => { for (let i = 0; i < s; i++) { await p.clock.runFor(1000); await p.waitForTimeout(25); } };   // room for the fetch chain on a slow runner (one flake in six at 10 ms)
const gaps = () => asks.slice(1).map((t, i) => Math.round((t - asks[i]) / 1000));
const ids = await p.evaluate(() => [...new Set([...document.querySelectorAll('[data-sq-line]')].map(x => x.getAttribute('data-sq-line')))]);
await adv(50);
ok('while a wheel shows, it asks every 15 s', asks.length >= 3 && gaps().every(g => g === 15), gaps());
ok('one request carries every ticket on the page, with the CSRF token', bodies.length > 0 && bodies.every(x => x.body.act === 'standing' && JSON.stringify(x.body.ids) === JSON.stringify(ids) && x.tok === 'T'), bodies[0]);
ok('the CSRF token is asked once, not before every ask', tokens === 1, tokens);
ok('the answer is drawn as text, never as markup', await p.evaluate(() => !document.querySelector('.st-one img') && /<img/.test(document.querySelector('[data-sq-line]').textContent)));
ok('the lateness and count are redrawn from the answer', await p.evaluate(() => document.querySelector('[data-sq-late]').textContent === 'Late by 7 days' && document.querySelector('[data-sq-count]').textContent === '2 of 2 tasks done'));
running = false; asks = []; await adv(16); await adv(130);
ok('once nothing runs, the wheel goes without a reload, and it asks every 60 s', await p.evaluate(() => document.querySelector('[data-sq-wheel]').hidden) && gaps().length >= 1 && gaps().every(g => g === 60), gaps());
asks = []; await p.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => true }); document.dispatchEvent(new Event('visibilitychange')); });
await adv(200);
ok('a hidden tab asks nothing', asks.length === 0, asks.length);
await p.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => false }); document.dispatchEvent(new Event('visibilitychange')); });
await adv(1);
ok('it asks at once when the tab shows again', asks.length === 1, asks.length);
mode = 'err'; asks = []; await adv(60 + 120 + 240 + 10);
ok('after a failure it backs off (120 s, then 240 s), never hammering', gaps().length >= 2 && gaps()[0] === 120 && gaps()[1] === 240, gaps());
ok('a failed ask asks for a new token', tokens >= 2, tokens);
ok('no browser dialog, ever (R24)', dialogs.length === 0, dialogs);
await b.close();
console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
