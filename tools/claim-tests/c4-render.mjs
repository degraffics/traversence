// tools/claim-tests/c4-render.mjs <root> [--shots <dir>] — support #322 C4, rendered in Chromium at 390 and 1280.
// <root> holds website/ and app/ (the live mirror with the zip laid over). The page is claim.php's own <style>, its
// business card box ($cardBox, printed by tools/claim-tests/c4-box.php from claim.php itself) inside the Add form's and
// the claim step's own fields (their lines taken from claim.php), with the real js/tv-ask.js and js/claim-card.js.
// The uploader (TvUpload) and /listing/api/claim-start.php are stood in: the uploader's own path is checked by
// tools/claim-tests/c4-card.php (the target) and runs for real on live. States, on Add and on claiming a listing:
// before a photo; after a photo with reading off (live today); after a read; a failed read; a photo that didn't send;
// Remove photo. Checks: Add fills only empty fields, each marked "Read from your card — please double-check.", and keeps
// what was typed; a claim says match / differs / photo only, never a block; no browser dialog; no sideways scroll at 390.
// --on (C4b, Jason's ruling, #322 move 1012: reading switched on): the box as claim.php prints it with reading on (no "coming"
// line), and a read held by a limit (the day's runs, the AI cap, the API balance's floor) says so and to type it in, with no
// "take it again". Shots are named <view>-on-<state>-<width>.png.
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('skip: playwright is not installed here'); process.exit(0); }

let root = process.argv[2] || '';
if (fs.existsSync(path.join(root, 'lib')) && !fs.existsSync(path.join(root, 'website'))) root = path.dirname(root);
const on = process.argv.includes('--on');
const shotsAt = process.argv.indexOf('--shots'), shots = shotsAt > 0 ? process.argv[shotsAt + 1] : '';
if (shots) fs.mkdirSync(shots, { recursive: true });
const here = path.dirname(new URL(import.meta.url).pathname);
const page = fs.readFileSync(path.join(root, 'website/claim.php'), 'utf8');
const style = page.slice(page.indexOf('<style>'), page.indexOf('</style>') + 8);
const box = (mode, entity, id, read) => execFileSync('php', [path.join(here, 'c4-box.php'), root, mode, String(entity), id, read ? '1' : '0'], { encoding: 'utf8' });
// a field's own lines from claim.php (its label and input), PHP values left out
const line = (needle) => { const l = page.split('\n').find((x) => x.includes(needle)); if (!l) throw new Error('not in claim.php: ' + needle); return l.replace(/<\?=[\s\S]*?\?>/g, '').replace(/<\?php[\s\S]*?\?>/g, ''); };
const tip = page.slice(page.indexOf('<div class="cl-tip">'), page.indexOf('</div>', page.indexOf('<div class="cl-tip">')) + 6);
const strip = '<ol class="cl-strip" aria-label="Three steps"><li class="on" aria-current="step"><i>1</i><span class="l">Confirm details</span><span class="s">Confirm</span></li><li class=""><i>2</i><span class="l">Enter email code</span><span class="s">Code</span></li><li class=""><i>3</i><span class="l">Publish stories &amp; offers</span><span class="s">Publish</span></li></ol>';

function html(view, read) {
  const add = `${strip}<form class="tv-bleed cl-card" id="cl-new" autocomplete="on"><h2>Your business</h2>${box('add', 0, 'cc-add', read)}
    <p class="cl-coming" aria-disabled="true">Fill this in from your website · <i>coming</i></p>
    ${line('id="n-name"')}
    <div style="display:grid;grid-template-columns:1fr 5rem;gap:.5rem"><div>${line('id="n-town"')}</div><div>${line('id="n-state"').replace('<input', '<input value="AZ"')}</div></div>
    ${line('id="n-phone"')}${line('id="n-email"')}${line('id="n-addr"')}${tip}
    <details class="cl-more"><summary>Add hours, website, Facebook &amp; what you offer (optional)</summary>${line('id="n-web"')}</details></form>`;
  const claim = `${strip}<form class="tv-bleed cl-card" id="cl-guest" autocomplete="on"><h2>Confirm details</h2>
    <div class="cl-biz"><div class="f"><span class="n">Ruby's Diner</span> <span class="cl-pill">No owner yet</span><div class="cl-m">St. Johns, AZ · 123 North Main Street</div></div></div>
    <p class="cl-m mt-2">Something wrong on it? Once you've claimed it, change it from your business dashboard: its name, address, phone and website go to our team for a quick check first.</p>
    ${box('claim', 7, 'cc-claim', read)}
    <label class="cl-lb" for="gc-role">Your role with the business</label><select class="cl-in" id="gc-role"><option>Owner</option></select>
    <label class="cl-lb" for="gc-phone">The phone you'll text from to get verified</label><input class="cl-in" id="gc-phone" value="(928) 555-0142"></form>`;
  return `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Claim</title><style>:root{--tv-link:#92400E;--tv-ink:#2A1B12}*{box-sizing:border-box}body{margin:0;background:#E4DCC5;color:#2A1B12;font:15px/1.45 system-ui,-apple-system,Segoe UI,sans-serif}
.bar{background:#3E2B1F;color:#EFE3C8;padding:.7rem 1rem;font:700 1.05rem Georgia,serif}main{max-width:42rem;margin:0 auto;padding:1rem}h1{font:700 1.75rem/1.2 Georgia,serif;margin:.3rem 0}
.mt-1{margin-top:.25rem}.mt-2{margin-top:.5rem}.mt-3{margin-top:.75rem}.flex{display:flex}.gap-2{gap:.5rem}.flex-wrap{flex-wrap:wrap}.underline{text-decoration:underline}.cl-lb{display:block;font-weight:600;font-size:.85rem;margin-top:.6rem}
@media (max-width:767px){main{padding:.6rem 3px}}</style>${style}</head>
<body><div class="bar">Traversence</div><main><div class="cl" id="claim" data-csrf="t"><h1>${view === 'add' ? 'Add your business' : 'Claim your business'}</h1>${view === 'add' ? add : claim}</div></main>
<script>
// the uploader stood in: what /api/upload.php's done step answers for target claim_card (window.SCEN picks the case)
window.TvUpload = { send: function (files, o) { return fetch('/stub-upload', { method: 'POST', body: JSON.stringify({ target: o.target, ctx: o.ctx, scen: window.SCEN, name: files[0].name }) })
  .then(function (r) { return r.json(); }).then(function (d) { if (!d.ok) throw new Error(d.error.message); return [d.data]; }); } };
</script><script src="/js/tv-ask.js"></script><script src="/js/claim-card.js"></script></body></html>`;
}

const READ = { name: "Ruby's Diner", person: 'Ruby Ortega', phone: '928-555-0142', email: 'ruby@rubysdiner.com', street: '123 N Main St', town: 'Saint Johns', state: 'AZ', website: 'rubysdiner.com' };
const NONE = Object.fromEntries(Object.keys(READ).map((k) => [k, '']));
const ANSWER = {
  off: { state: 'off', fields: NONE, why: '', check: null },
  read: { state: 'read', fields: READ, why: '', check: null },
  readClaim: { state: 'read', fields: READ, why: '', check: { result: 'match', same: ['name', 'phone', 'street', 'town'], differs: [] } },
  differs: { state: 'read', fields: { ...READ, phone: '928-555-7777' }, why: '', check: { result: 'differs', same: ['name', 'street'], differs: ['phone'] } },
  offClaim: { state: 'off', fields: NONE, why: '', check: { result: 'photo', same: [], differs: [] } },
  failed: { state: 'failed', fields: NONE, why: 'We couldn\'t read that card.', check: null },
  held: { state: 'failed', fields: NONE, why: 'We can\'t read cards just now.', held: true, check: null },
};
const card = path.join(shots || '/tmp', 'c4-card-photo.jpg');
execFileSync('php', ['-r', `$i=imagecreatetruecolor(1050,600);imagefill($i,0,0,imagecolorallocate($i,247,239,220));$k=imagecolorallocate($i,62,43,31);imagefilledrectangle($i,0,0,1050,90,$k);imagestring($i,5,40,140,"RUBY'S DINER",$k);imagestring($i,5,40,200,'Ruby Ortega, Owner',$k);imagestring($i,5,40,260,'928-555-0142  ruby@rubysdiner.com',$k);imagestring($i,5,40,320,'123 N Main St, Saint Johns, AZ',$k);imagejpeg($i,'${card}',85);`]);

let fail = 0, n = 0;
const ok = (c, what) => { n++; console.log((c ? 'ok   ' : 'FAIL ') + what); if (!c) fail++; };
const browser = await chromium.launch();
for (const width of [390, 1280]) {
  for (const view of ['add', 'claim']) {
    const ctx = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: shots ? 2 : 1 });
    const p = await ctx.newPage();
    const errors = []; p.on('pageerror', (e) => errors.push(String(e)));
    let dialogs = 0; p.on('dialog', (d) => { dialogs++; d.dismiss(); });
    let removed = 0;
    await p.route('http://claim.test/**', async (route) => {
      const u = new URL(route.request().url());
      if (u.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html(view, on) });
      if (u.pathname.startsWith('/js/')) return route.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(path.join(root, 'website', u.pathname)) });
      if (u.pathname === '/stub-upload') {
        const q = JSON.parse(route.request().postData() || '{}');
        if (q.target !== 'claim_card' || q.ctx.mode !== view || (view === 'claim' && q.ctx.entity !== 7)) return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: false, error: { message: 'wrong target or ctx' } }) });
        if (q.scen === 'error') return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: false, error: { message: 'card.jpg: a photo of your card can be JPEG, PNG or WEBP.' } }) });
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data: { card: ANSWER[q.scen], message: 'Card photo received. It\'s kept private.' } }) });
      }
      if (u.pathname === '/listing/api/claim-start.php') { const q = JSON.parse(route.request().postData() || '{}'); if (q.action === 'card_remove') removed++; return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data: { removed: true } }) }); }
      return route.fulfill({ status: 404, body: '' });
    });
    await p.goto('http://claim.test/');
    const W = `[${width} ${view}]`;
    const shot = async (name) => { if (shots) await p.screenshot({ path: path.join(shots, `${view}-${on ? 'on-' : ''}${name}-${width}.png`), fullPage: true }); };
    const wide = async () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    const msg = async () => (await p.textContent('[data-card-msg]')).trim();
    const pick = async (scen) => { await p.evaluate((s) => { window.SCEN = s; }, scen); await p.setInputFiles('[data-card-input]', card); await p.waitForFunction(() => !/Sending/.test(document.querySelector('[data-card-msg]').textContent)); };
    const inp = p.locator('[data-card-input]');

    // before a photo
    ok(await p.isVisible('label.cl-b.w >> text=Snap a Photo of Your Business Card'), W + ' the button reads "Snap a Photo of Your Business Card"');
    ok(await inp.getAttribute('accept') === 'image/*' && await inp.getAttribute('capture') === 'environment', W + ' the camera input: accept=image/*, capture=environment');
    ok(await p.isVisible('text=For verification & quick setup only — never shown publicly.'), W + ' the privacy note is under the button');
    if (on) ok(await p.isHidden('[data-card-out]') && await p.locator('[data-card-coming]').count() === 0, W + ' reading on: nothing shown yet, and no "coming" line');
    else ok(await p.isHidden('[data-card-out]') && await p.isVisible('[data-card-coming]'), W + ' nothing shown yet but "coming" (reading is off)');
    ok(await wide(), W + ' no sideways scroll before a photo');
    await shot('1-before');

    if (view === 'add') {
      await p.fill('#n-name', 'Rubys');   // typed before the photo: kept
      await pick('off');
      ok(/Got your card\./.test(await msg()) && /type your details below/.test(await msg()), W + ' reading off: "Got your card." and type your details below');
      ok(await p.inputValue('#n-phone') === '' && await p.locator('[data-card-mark]').count() === 0, W + ' reading off: nothing filled in');
      ok(await p.isVisible('[data-card-thumb]') && await p.isHidden('[data-card-coming]'), W + ' the photo shows on the page (from the phone, never sent back)');
      await shot('2-off');
      await pick('read');
      ok(await p.inputValue('#n-phone') === '928-555-0142' && await p.inputValue('#n-addr') === '123 N Main St' && await p.inputValue('#n-town') === 'Saint Johns' && await p.inputValue('#n-email') === 'ruby@rubysdiner.com', W + ' a read fills the empty fields');
      ok(await p.inputValue('#n-name') === 'Rubys' && /kept what you'd typed for the name/.test(await msg()), W + ' what was typed is kept, and said');
      ok(await p.locator('[data-card-mark]').count() === 5 && (await p.textContent('#n-phone + [data-card-mark]')).trim() === 'Read from your card — please double-check.' && /town and state/.test(await p.textContent('#n-town + [data-card-mark]')), W + ' each filled field is marked "Read from your card — please double-check."');
      ok(await p.inputValue('#n-web') === 'rubysdiner.com' && await p.evaluate(() => document.querySelector('#n-web').closest('details').open), W + ' the website goes into the optional drawer, opened');
      ok(/Google or Facebook listing/.test(await msg()), W + ' the NAP tip goes with it');
      ok(await wide(), W + ' no sideways scroll after a read');
      await shot('3-read');
      await pick('failed');
      ok(/couldn't read that card/.test(await msg()) && /Type your details below instead/.test(await msg()) && /take it again in good light/.test(await msg()) && await p.inputValue('#n-phone') === '928-555-0142', W + ' a failed read: type it in instead (R26), or take it again; what the earlier photo filled in stays, still marked');
      await shot('4-failed');
      await pick('held');
      ok(/We can't read cards just now\./.test(await msg()) && /Type your details below instead/.test(await msg()) && !/take it again/.test(await msg()), W + ' held by a limit: "We can\'t read cards just now." and type it in instead, no "take it again"');
      await shot('4b-held');
    } else {
      await pick('offClaim');
      ok(/compares it with this listing/.test(await msg()) && /Nothing is held up/.test(await msg()), W + ' reading off: our team compares it, nothing held up');
      await shot('2-off');
      await pick('readClaim');
      ok(/Your card matches this listing/.test(await msg()) && /name, phone, street and town/.test(await msg()) && /alongside your email code/.test(await msg()), W + ' a read that matches: a signal beside the email code');
      ok(await p.inputValue('#gc-phone') === '(928) 555-0142', W + ' a claim\'s fields are left as they are');
      await shot('3-read');
      await pick('differs');
      ok(/Its phone differs from the listing/.test(await msg()) && /nothing is held up/.test(await msg()), W + ' a difference: a quick check, never a block');
      await shot('3b-differs');
      await pick('failed');
      ok(/couldn't read that card/.test(await msg()) && /Type your details in instead/.test(await msg()), W + ' a failed read: type it in instead');
      await shot('4-failed');
      await pick('held');
      ok(/We can't read cards just now\./.test(await msg()) && /Type your details in instead/.test(await msg()) && !/take it again/.test(await msg()), W + ' held by a limit: type it in instead, no "take it again"');
      await shot('4b-held');
    }
    await pick('error');
    ok(/didn't send/.test(await msg()), W + ' a photo that didn\'t send says so, with the way forward');
    await p.click('[data-card-remove]');
    await p.waitForFunction(() => document.querySelector('[data-card-out]').hidden);
    ok(removed === 1 && (on ? await p.locator('[data-card-coming]').count() === 0 : await p.isVisible('[data-card-coming]')), W + ' Remove photo: asks the server to delete it, and the box is back as it was');
    ok(dialogs === 0, W + ' no browser dialogs');
    ok(errors.length === 0, W + ' no script errors' + (errors.length ? ': ' + errors.join('; ') : ''));
    await ctx.close();
  }
}
await browser.close();
console.log(`\n${n} checks, ${fail} failed`);
process.exit(fail ? 1 : 0);
