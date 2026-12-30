// tools/claim-tests/c5-render.mjs <root> [--shots <dir>] — support #322 C5, rendered in Chromium at 390 and 1280.
// <root> holds website/ and app/ (the live mirror with the zip laid over). The page is claim.php's own <style>, its card
// box and website box ($cardBox, $siteBox, printed by tools/claim-tests/c5-box.php from claim.php itself) inside the Add
// form's and the claim step's own fields (their lines taken from claim.php), with the real js/tv-ask.js and js/claim-site.js.
// /listing/api/claim-start.php is stood in with what ClaimSite::read answers (its own path is tools/claim-tests/c5-site.php;
// it runs for real on live). States, on Add and on claiming a listing: before; after a read; a failed read; a refused address;
// a claim's match and difference; Undo / Remove. Checks: Add fills only empty fields, each marked "Read from your website —
// please double-check.", keeps what was typed, and keeps the link on a failed read; a claim says match / differs, never a
// block; Enter reads the site and never sends the form; no browser dialog; no script error; no sideways scroll at 390.
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('skip: playwright is not installed here'); process.exit(0); }

let root = process.argv[2] || '';
if (fs.existsSync(path.join(root, 'lib')) && !fs.existsSync(path.join(root, 'website'))) root = path.dirname(root);
const shotsAt = process.argv.indexOf('--shots'), shots = shotsAt > 0 ? process.argv[shotsAt + 1] : '';
if (shots) fs.mkdirSync(shots, { recursive: true });
const here = path.dirname(new URL(import.meta.url).pathname);
const page = fs.readFileSync(path.join(root, 'website/claim.php'), 'utf8');
const style = page.slice(page.indexOf('<style>'), page.indexOf('</style>') + 8);
const boxes = (mode, entity, cid, sid) => execFileSync('php', [path.join(here, 'c5-box.php'), root, mode, String(entity), cid, sid], { encoding: 'utf8' });
const line = (needle) => { const l = page.split('\n').find((x) => x.includes(needle)); if (!l) throw new Error('not in claim.php: ' + needle); return l.replace(/<\?=[\s\S]*?\?>/g, '').replace(/<\?php[\s\S]*?\?>/g, ''); };
const tip = page.slice(page.indexOf('<div class="cl-tip">'), page.indexOf('</div>', page.indexOf('<div class="cl-tip">')) + 6);
const strip = '<ol class="cl-strip" aria-label="Three steps"><li class="on" aria-current="step"><i>1</i><span class="l">Confirm details</span><span class="s">Confirm</span></li><li class=""><i>2</i><span class="l">Enter email code</span><span class="s">Code</span></li><li class=""><i>3</i><span class="l">Publish stories &amp; offers</span><span class="s">Publish</span></li></ol>';

function html(view) {
  const add = `${strip}<form class="tv-bleed cl-card" id="cl-new" data-signed="0" autocomplete="on"><h2>Your business</h2>${boxes('add', 0, 'cc-add', 'cs-add')}
    ${line('id="n-name"')}
    <div style="display:grid;grid-template-columns:1fr 5rem;gap:.5rem"><div>${line('id="n-town"')}</div><div>${line('id="n-state"').replace('<input', '<input value="AZ"')}</div></div>
    ${line('id="n-phone"')}${line('id="n-email"')}${line('id="n-addr"')}${tip}
    <details class="cl-more"><summary>Add hours, website, Facebook &amp; what you offer (optional)</summary>${line('id="n-fb"')}${line('id="n-web"')}${line('id="n-hours"')}</details>
    <button class="cl-b go w mt-3" type="submit" data-guest-send>Email Me My Activation Code</button></form>`;
  const claim = `${strip}<form class="tv-bleed cl-card" id="cl-guest" autocomplete="on"><h2>Confirm details</h2>
    <div class="cl-biz"><div class="f"><span class="n">Ruby's Diner</span> <span class="cl-pill">No owner yet</span><div class="cl-m">St. Johns, AZ · 123 North Main Street</div></div></div>
    <p class="cl-m mt-2">Something wrong on it? Once you've claimed it, change it from your business dashboard: its name, address, phone and website go to our team for a quick check first.</p>
    ${boxes('claim', 7, 'cc-claim', 'cs-claim')}
    <label class="cl-lb" for="gc-role">Your role with the business</label><select class="cl-in" id="gc-role"><option>Owner</option></select>
    <label class="cl-lb" for="gc-phone">The phone you'll text from to get verified</label><input class="cl-in" id="gc-phone" value="(928) 555-0142">
    <button class="cl-b go w mt-3" type="submit" data-guest-send>Email Me My Activation Code</button></form>`;
  return `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Claim</title><style>:root{--tv-link:#92400E;--tv-ink:#2A1B12}*{box-sizing:border-box}body{margin:0;background:#E4DCC5;color:#2A1B12;font:15px/1.45 system-ui,-apple-system,Segoe UI,sans-serif}
.bar{background:#3E2B1F;color:#EFE3C8;padding:.7rem 1rem;font:700 1.05rem Georgia,serif}main{max-width:42rem;margin:0 auto;padding:1rem}h1{font:700 1.75rem/1.2 Georgia,serif;margin:.3rem 0}
.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.flex{display:flex}.gap-2{gap:.5rem}.flex-wrap{flex-wrap:wrap}.underline{text-decoration:underline}.w{width:100%;justify-content:center}
@media (max-width:767px){main{padding:.6rem 3px}}</style>${style}</head>
<body><div class="bar">Traversence</div><main><div class="cl" id="claim" data-csrf="t"><h1>${view === 'add' ? 'Add your business' : 'Claim your business'}</h1>${view === 'add' ? add : claim}</div></main>
<script src="/js/tv-ask.js"></script><script src="/js/claim-site.js"></script>
<script>document.addEventListener('submit', function (e) { e.preventDefault(); window.SUBMITS = (window.SUBMITS || 0) + 1; });</script></body></html>`;
}

const READ = { name: "Ruby's Diner", phone: '928-555-0142', email: 'hello@rubysdiner.com', street: '123 N. Main St.', town: 'St. Johns', state: 'AZ', hours: 'Mo-Fr 07:00-14:00', website: 'https://rubysdiner.com/' };
const WHY = { timeout: 'That site didn\'t answer in time.' };
// what ClaimSite::read answers, by the address typed
function answer(q) {
  const u = String(q.url || '');
  if (/facebook/.test(u)) return { ok: false, error: { code: 'invalid', message: 'We don\'t read Facebook or other social pages here (their terms). Put the link under Facebook below, and type the basics in: our team can look at it.' } };
  if (/slow/.test(u)) return { ok: true, site: { state: 'failed', url: 'https://slowsite.com/', fields: [], why: WHY.timeout, locations: 0, check: q.mode === 'claim' ? { result: 'read', same: [], differs: [] } : null } };
  if (/other/.test(u)) return { ok: true, site: { state: 'read', url: 'https://rubysdiner.com/', fields: { ...READ, phone: '928-555-7777' }, why: '', locations: 1, check: { result: 'differs', same: ['website', 'name', 'street'], differs: ['phone'] } } };
  return { ok: true, site: { state: 'read', url: 'https://rubysdiner.com/', fields: READ, why: '', locations: 1, check: q.mode === 'claim' ? { result: 'match', same: ['website', 'name', 'phone', 'street', 'town'], differs: [] } : null } };
}

let fail = 0, n = 0;
const ok = (c, what) => { n++; console.log((c ? 'ok   ' : 'FAIL ') + what); if (!c) fail++; };
const browser = await chromium.launch();
for (const width of [390, 1280]) {
  for (const view of ['add', 'claim']) {
    const ctx = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: shots ? 2 : 1 });
    const p = await ctx.newPage();
    const errors = []; p.on('pageerror', (e) => errors.push(String(e)));
    let dialogs = 0; p.on('dialog', (d) => { dialogs++; d.dismiss(); });
    const sent = [];
    await p.route('http://claim.test/**', async (route) => {
      const u = new URL(route.request().url());
      if (u.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html(view) });
      if (u.pathname.startsWith('/js/')) return route.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(path.join(root, 'website', u.pathname)) });
      if (u.pathname === '/listing/api/claim-start.php') {
        const q = JSON.parse(route.request().postData() || '{}'); sent.push(q);
        if (q.action === 'site_forget') return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, forgotten: true }) });
        await new Promise((r) => setTimeout(r, 150));
        const a = answer({ ...q, url: /^tvb64:/.test(q.url || '') ? Buffer.from(q.url.slice(6), 'base64').toString() : q.url });
        return route.fulfill({ status: a.ok ? 200 : 422, contentType: 'application/json', body: JSON.stringify(a) });
      }
      return route.fulfill({ status: 404, body: '' });
    });
    await p.goto('http://claim.test/');
    const W = `[${width} ${view}]`;
    const shot = async (name) => { if (shots) await p.screenshot({ path: path.join(shots, `${view}-${name}-${width}.png`), fullPage: true }); };
    const wide = async () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    const msg = async () => (await p.textContent('[data-site-msg]')).trim();
    const read = async (url, how) => {
      await p.fill('[data-site-url]', url);
      if (how === 'enter') await p.press('[data-site-url]', 'Enter'); else await p.click('[data-site-go]');
      await p.waitForFunction(() => !/Reading your website/.test(document.querySelector('[data-site-msg]').textContent));
    };
    const add = view === 'add';

    // before
    ok(await p.isVisible(`text=${add ? 'Fill this in from your website' : 'Check it against your website'}`) && await p.isVisible(`[data-site-go] >> text=${add ? 'Fill it in' : 'Check it'}`), W + ' the website box: its label and one button');
    ok(await p.locator('.cl-coming').count() === 0, W + ' the greyed "coming" line is gone');
    ok(await p.getAttribute('[data-site-url]', 'inputmode') === 'url' && await p.getAttribute('[data-site-url]', 'type') === 'text' && await p.getAttribute('[data-site-url]', 'name') === null, W + ' the address box: a URL keyboard, not sent with the claim form, never blocks it');
    ok(await p.isHidden('[data-site-out]'), W + ' nothing shown yet');
    ok(await wide(), W + ' no sideways scroll before a read');
    await shot('1-before');

    // an empty press, then a refused address
    await p.click('[data-site-go]');
    ok(/Type your website's address first/.test(await msg()) && sent.length === 0, W + ' nothing typed: says so, nothing sent');
    await read('facebook.com/rubysdiner');
    ok(/don't read Facebook/.test(await msg()) && /type the basics in/.test(await msg()), W + ' a refused address: the server\'s reason with the way forward (R26)');
    ok(sent.length && /^tvb64:/.test(sent[sent.length - 1].url) === false, W + ' a plain name goes as typed (no :// to wrap)');
    await read('https://slowsite.com');
    ok(/^tvb64:/.test(sent[sent.length - 1].url), W + ' an address with :// goes wrapped past ModSecurity (tvSafe, R32)');
    ok(/Couldn't read that site automatically\./.test(await msg()) && /didn't answer in time/.test(await msg()), W + ' a failed read says what happened');
    if (add) {
      ok(/We saved the link and you can fill in the basics below\./.test(await msg()) && await p.inputValue('#n-web') === 'https://slowsite.com/' && await p.evaluate(() => document.querySelector('#n-web').closest('details').open), W + ' a failed read on Add: the spec\'s words, and the link kept in Website (the drawer opened)');
    } else {
      ok(/kept the link for our team; your claim goes ahead as usual/.test(await msg()), W + ' a failed read on a claim: nothing is held up');
    }
    ok(await wide(), W + ' no sideways scroll after a failed read');
    await shot('4-failed');
    if (add) { await p.click('[data-site-undo]'); ok(await p.inputValue('#n-web') === '' && await p.isHidden('[data-site-out]'), W + ' Undo after a failed read: the kept link goes too'); await p.evaluate(() => document.querySelectorAll('.tv-note').forEach((x) => x.remove())); }

    if (add) {
      await p.fill('#n-name', 'Rubys');   // typed before the read: kept
      await read('rubysdiner.com', 'enter');
      ok(await p.evaluate(() => window.SUBMITS || 0) === 0 && sent[sent.length - 1].action === 'site_read' && sent[sent.length - 1].mode === 'add', W + ' Enter in the box reads the site; the claim form isn\'t sent');
      ok(sent[sent.length - 1].town === 'St. Johns' || sent[sent.length - 1].town === '', W + ' the typed town goes with it (to pick the right location)');
      ok(await p.inputValue('#n-phone') === '928-555-0142' && await p.inputValue('#n-addr') === '123 N. Main St.' && await p.inputValue('#n-email') === 'hello@rubysdiner.com' && await p.inputValue('#n-hours') === 'Mo-Fr 07:00-14:00' && await p.inputValue('#n-web') === 'https://rubysdiner.com/', W + ' a read fills the empty fields: phone, email, street, hours, website');
      ok(await p.inputValue('#n-name') === 'Rubys' && /kept what you'd typed for the name/.test(await msg()), W + ' what was typed is kept, and said');
      ok((await p.textContent('#n-phone + [data-site-mark]')).trim() === 'Read from your website — please double-check.' && /your activation code goes here/.test(await p.textContent('#n-email + [data-site-mark]')), W + ' each filled field is marked "Read from your website — please double-check." (the email: the code goes there)');
      ok(/Google or Facebook listing/.test(await msg()), W + ' the NAP tip goes with it');
      ok(await wide(), W + ' no sideways scroll after a read');
      await shot('2-read');
      await p.fill('#n-addr', '125 N. Main St.');   // changed after the read: Undo leaves it
      await p.click('[data-site-undo]');
      ok(await p.inputValue('#n-phone') === '' && await p.inputValue('#n-email') === '' && await p.inputValue('#n-addr') === '125 N. Main St.' && await p.inputValue('#n-name') === 'Rubys' && await p.locator('[data-site-mark]').count() === 0, W + ' Undo: what was filled goes back as it was; what was changed since, or typed, stays');
      ok(sent[sent.length - 1].action === 'site_forget', W + ' Undo also drops this visit\'s read on the server');
    } else {
      await read('rubysdiner.com');
      ok(/Your website matches this listing/.test(await msg()) && /website, name, phone, street and town/.test(await msg()) && /alongside your email code/.test(await msg()), W + ' a match: a signal beside the email code');
      ok(sent[sent.length - 1].entity_id === 7 && sent[sent.length - 1].mode === 'claim', W + ' the read is for this listing');
      ok(await p.inputValue('#gc-phone') === '(928) 555-0142', W + ' a claim\'s fields are left as they are');
      ok(await wide(), W + ' no sideways scroll after a match');
      await shot('3-match');
      await read('rubysdiner.com/other');
      ok(/Its phone differs from the listing/.test(await msg()) && /nothing is held up/.test(await msg()), W + ' a difference: a quick check, never a block');
      await shot('3b-differs');
      await p.click('[data-site-undo]');
      ok(await p.isHidden('[data-site-out]') && sent[sent.length - 1].action === 'site_forget', W + ' Remove the check: dropped on the server, the box as it was');
    }
    ok(dialogs === 0, W + ' no browser dialogs');
    ok(errors.length === 0, W + ' no script errors' + (errors.length ? ': ' + errors.join('; ') : ''));
    await ctx.close();
  }
}
await browser.close();
console.log(`\n${n} checks, ${fail} failed`);
process.exit(fail ? 1 : 0);
