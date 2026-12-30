// tools/claim-tests/c3b-render.mjs <root> [--shots <dir>] — support #322 C3b, rendered in Chromium at 390 and 1280.
// <root> holds website/ (the live mirror with the zip laid over). The page is claim.php's own <style> and its "Who & Where"
// form (PHP left out; the live shell needs the database), with the real js/tv-ask.js and js/claim-gate.js, and
// /listing/api/claim-start.php answered by a stand-in. Checks: (1) 'Fill in "Where · Town, state or ZIP" first.' goes
// by itself when Where is typed in, and when the form is sent; (2) a ZIP shows "85936 · Saint Johns, AZ" and the state
// box follows it; (3) an unknown ZIP says so with the way forward; (4) no sideways scroll at 390.
// Then the same notice on another kind of form (a plain POST form, two required fields) to check other pages aren't broken.
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('skip: playwright is not installed here'); process.exit(0); }

let root = process.argv[2] || '';
if (fs.existsSync(path.join(root, 'lib')) && !fs.existsSync(path.join(root, 'website'))) root = path.dirname(root);
const shotsAt = process.argv.indexOf('--shots'), shots = shotsAt > 0 ? process.argv[shotsAt + 1] : '';
const page = fs.readFileSync(path.join(root, 'website/claim.php'), 'utf8');
const style = page.slice(page.indexOf('<style>'), page.indexOf('</style>') + 8);
const a = page.indexOf('<form class="tv-bleed cl-card" id="cl-gate"'), b = page.indexOf('<div id="cl-found"');
const form = page.slice(a, b).replace(/<\?php[\s\S]*?\?>/g, '').replace(/<\?=[\s\S]*?\?>/g, (m) => /'AZ'/.test(m) ? 'AZ' : '');
const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Claim or Add Your Free Listing</title><style>:root{--tv-link:#92400E;--tv-ink:#2A1B12;--tv-crimson:#991B1B;--tv-moss:#4D7C0F}
*{box-sizing:border-box}body{margin:0;background:#E4DCC5;color:#2A1B12;font:15px/1.45 system-ui,-apple-system,Segoe UI,sans-serif}
.bar{background:#3E2B1F;color:#EFE3C8;padding:.7rem 1rem;font:700 1.05rem Georgia,serif}main{max-width:42rem;margin:0 auto;padding:1rem}
h1{font:700 1.75rem/1.2 Georgia,serif;margin:.3rem 0}.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.underline{text-decoration:underline}
.cl-b.go{background:#3E2B1F;color:#F7EFDC;border-color:#3E2B1F}
@media (max-width:767px){main{padding:.6rem 3px}.tv-bleed{margin-left:0;margin-right:0}}</style>${style}</head>
<body><div class="bar">Traversence</div><main><div class="cl" id="claim" data-csrf="t"><h1>Claim or Add Your Free Listing</h1>
<p class="cl-s mt-1">Let's check if your business is already on Traversence.</p>${form}<div id="cl-found" aria-live="polite"></div></div>
<form id="other" method="post" action="/x"><label for="o1">Your email</label><input id="o1" name="email" required><label for="o2">Your name</label><input id="o2" name="nm" required><button>Send</button></form></main>
<script src="/js/tv-ask.js"></script><script src="/js/claim-gate.js"></script></body></html>`;

const ZIPS = { '85936': { zip: '85936', town: 'Saint Johns', state: 'AZ' } };
let fail = 0, n = 0;
const ok = (c, what) => { n++; console.log((c ? 'ok   ' : 'FAIL ') + what); if (!c) fail++; };
const browser = await chromium.launch();
for (const width of [390, 1280]) {
  const ctx = await browser.newContext({ viewport: { width, height: 860 }, deviceScaleFactor: shots ? 2 : 1 });
  const p = await ctx.newPage();
  const errors = []; p.on('pageerror', (e) => errors.push(String(e)));
  let dialogs = 0; p.on('dialog', (d) => { dialogs++; d.dismiss(); });
  await p.route('http://claim.test/**', async (route) => {
    const u = new URL(route.request().url());
    if (u.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
    if (u.pathname.startsWith('/js/')) return route.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(path.join(root, 'website', u.pathname)) });
    if (u.pathname === '/listing/api/claim-start.php') {
      const q = JSON.parse(route.request().postData() || '{}');
      let zip = null, town = q.town, state = q.state;
      if (/^\d{5}$/.test(q.town)) {
        zip = ZIPS[q.town] || null;
        if (!zip) return route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify(q.action === 'suggest' ? { ok: true, results: [], zip: null, unknown_zip: true }
          : { ok: false, error: { code: 'unknown_zip', message: "We don't know the ZIP code " + q.town + '. Check its 5 digits, or type the town and state instead (like Saint Johns, AZ).' } }) });
        town = zip.town; state = zip.state;
      }
      const hit = { id: 1, name: 'Lamplighter Cafe', city: 'St. Johns', state: 'AZ', address: '45 W Cleveland St', category: 'Restaurant', claimed: false, match: 'exact' };
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(q.action === 'suggest' ? { ok: true, results: [hit], zip } : { ok: true, route: 'one', results: [hit], name: q.name, town, state, zip }) });
    }
    return route.fulfill({ status: 404, body: '' });
  });
  await p.goto('http://claim.test/');
  const notes = () => p.locator('.tv-note').count();
  const W = `[${width}]`;

  // (1) the bug: the notice goes once Where is typed in, and once the form is sent
  ok((await p.textContent('label[for=g-town]')).trim() === 'Where · Town, state or ZIP', W + ' the label reads "Where · Town, state or ZIP"');
  await p.fill('#g-name', 'Lamplighter Cafe');
  await p.click('#cl-gate [type=submit]');
  ok(await notes() === 1 && /Fill in "Where · Town, state or ZIP" first\./.test(await p.textContent('.tv-note')), W + ' an empty Where shows the site\'s notice, not the browser\'s');
  await p.type('#g-town', '8');
  ok(await notes() === 0, W + ' the notice goes as soon as Where is typed in');
  await p.fill('#g-town', '');
  await p.click('#cl-gate [type=submit]');
  ok(await notes() === 1, W + ' shown again on the next empty try');
  await p.evaluate(() => { const t = document.getElementById('g-town'); t.value = '85936'; t.form.requestSubmit(); });   // filled with no input event (autofill), then sent
  await p.waitForSelector('#cl-found .cl-biz');
  ok(await notes() === 0, W + ' the notice goes when the form is sent, even if the field was filled without typing');

  // (2) a ZIP resolved
  await p.waitForSelector('[data-zip-place]:not([hidden])');
  ok((await p.textContent('[data-zip-place]')).trim() === '85936 · Saint Johns, AZ', W + ' a ZIP shows "85936 · Saint Johns, AZ"');
  ok(await p.inputValue('#g-state') === 'AZ', W + ' the state box follows the ZIP');
  ok(/Is this your business\?/.test(await p.textContent('#cl-found')), W + ' the ZIP\'s town is searched: Is this your business?');
  const sideways = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  ok(sideways <= 0, W + ' no sideways scroll (' + sideways + 'px)');
  if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.evaluate(() => { scrollTo(0, 0); document.getElementById('other').hidden = true; }); await p.screenshot({ path: path.join(shots, `c3b-zip-${width}.png`), fullPage: true }); await p.evaluate(() => { document.getElementById('other').hidden = false; }); }

  // back to a town: the ZIP line goes
  await p.fill('#g-town', 'Payson');
  ok(await p.locator('[data-zip-place]').isHidden(), W + ' typing a town hides the ZIP line');

  // (3) an unknown ZIP
  await p.fill('#g-town', '99999');
  await p.click('#cl-gate [type=submit]');
  await p.waitForFunction(() => /ZIP code 99999/.test(document.querySelector('#cl-gate .cl-msg').textContent));
  const m = await p.textContent('#cl-gate .cl-msg');
  ok(/don't know the ZIP code 99999/.test(m) && /type the town and state instead/.test(m), W + ' an unknown ZIP says so and offers the way forward');
  ok(await p.evaluate(() => document.activeElement.id) === 'g-town' && await p.locator('[data-zip-place]').isHidden(), W + ' Where is ready to retype, no stale town line');
  ok(await p.locator('#cl-found .cl-biz').count() === 0, W + ' the last search\'s results aren\'t left under it');
  if (shots) { await p.evaluate(() => { document.getElementById('other').hidden = true; }); await p.screenshot({ path: path.join(shots, `c3b-unknown-${width}.png`), fullPage: true }); await p.evaluate(() => { document.getElementById('other').hidden = false; }); }

  // another page's form: the first empty field's notice, gone on input; the next field's own notice still shows
  await p.click('#other button');
  ok(await notes() === 1 && /Fill in "Your email" first\./.test(await p.locator('.tv-note').last().textContent()), W + ' another form: its notice shows');
  await p.fill('#o1', 'a@b.c');
  ok(await notes() === 0, W + ' another form: it goes on input');
  await p.click('#other button');
  ok(await notes() === 1 && /Fill in "Your name" first\./.test(await p.locator('.tv-note').last().textContent()), W + ' another form: the next empty field gets its own notice');
  await p.click('.tv-note .tv-note-x');
  ok(await notes() === 0, W + ' its × still closes it');
  ok(dialogs === 0, W + ' no browser dialogs (R24)');
  ok(errors.length === 0, W + ' no script errors' + (errors.length ? ': ' + errors.join('; ') : ''));
  await ctx.close();
}
await browser.close();
console.log(`\n${n} checks, ${fail} failed`);
process.exit(fail ? 1 : 0);
