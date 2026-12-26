// #2372 R3c-1: renders each business and change-of-customer state at 1280 and 390 on the real /qr/cart.php (render-router.php, the test
// database), with the site's own scripts (go-codes.js, tv-ask.js); only the JSON answers are stand-ins. Usage: node render.mjs <base> <outdir>
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [base, out] = process.argv.slice(2);
const L = (lines) => ({ count: lines.length, lines, saved: [], subtotal_cents: lines.reduce((s, l) => s + l.cents, 0), undo: null, locked: '', tax_note: lines.some((l) => l.kind === 'code') ? 'on GO Codes, from the billing address' : '', codes_off_cents: 0 });
const can = { remove: true, save: true };
const BIZ = [{ key: 'code:31', kind: 'code', item: 'url', name: 'Spring menu', cents: 495, per: 'once', can }, { key: 'plan:12', kind: 'pack', item: 'storage_25', name: '+25 GB storage', cents: 295, unit_cents: 295, qty: 1, per: 'a month', can: { ...can, qty: true } }];
const MINE = [{ key: 'code:30', kind: 'code', item: 'wifi', name: 'Garage sale', cents: 495, per: 'once', can }, { key: 'plan:7', kind: 'domain', item: 'domain_purchase', name: 'samrivera-photos.com', cents: 1599, per: 'a year', can },
  { key: 'plan:8', kind: 'pack', item: 'storage_50', name: '+50 GB storage', cents: 595, unit_cents: 595, qty: 1, per: 'a month', can: { ...can, qty: true } }, { key: 'plan:9', kind: 'plan', item: 'personal_plus', name: 'Personal Plus', cents: 495, per: 'a month', can }];
const it = (key, kind, title, cents, fit, why = '', note = '', to = cents) => ({ key, kind, item: kind, title, cents, fit, why, note, to_cents: to });
const ACCTS = [
  { type: 'listing', id: 40, name: 'Brew House', key: 'entity:40', role: 'Owner', moves: 3, total: 4, greyed: false, why: '', items: [it('qr_issued:30', 'go_code', 'Garage sale', 495, 'move'), it('domain_cart:7', 'domain', 'samrivera-photos.com', 1599, 'move'),
    it('cart_plans:8', 'pack', '+50 GB storage', 595, 'move', '', 'for Brew House\u2019s Gallery, not yours, on its Core Partner plan: $3.07 to Jan 9, then $5.95/month', 307), it('cart_plans:9', 'plan', 'Personal Plus', 495, 'stay', 'That plan is for a personal account.')] },
  { type: 'listing', id: 43, name: 'Pine Ridge Cabins', key: 'entity:43', role: 'Accountant', moves: 3, total: 4, greyed: false, why: '', items: [it('qr_issued:30', 'go_code', 'Garage sale', 495, 'move'), it('domain_cart:7', 'domain', 'samrivera-photos.com', 1599, 'merge', 'It\u2019s in Pine Ridge Cabins\u2019s cart already.'),
    it('cart_plans:8', 'pack', '+50 GB storage', 595, 'waits', 'Waits for a plan'), it('cart_plans:9', 'plan', 'Personal Plus', 495, 'stay', 'That plan is for a personal account.')] },
  { type: 'listing', id: 44, name: 'Lakeside Grill', key: 'entity:44', role: 'Manager', moves: 0, total: 4, greyed: true, why: 'An order for Lakeside Grill is going through: wait for it to finish.', items: [] }];
const W = { cards: [{ pick: 'w:1', label: 'Mastercard \u00b7\u00b71881', exp: '2028-03', default: true }], pick: 'w:1' };
const BILL = { name: 'Brew House', street: '950 E Deuce of Clubs', city: 'Show Low', state: 'AZ', zip: '85901' };
const HOLD = (state, extra = {}) => ({ id: 91, no: '1042', state, open: state === 'held', unanswered: false, slow: false, keep: false, email: 'owner@brewhouse.example', at: '2026-12-26T18:00:00Z', closed: state === 'held' ? null : '2026-12-26T18:01:00Z',
  held_cents: 790 + 58, captured_cents: state === 'captured' ? 848 : 0, kept_cents: 848, failed: [], release: state === 'voided' ? 'The hold is released by your bank. It usually leaves your statement within 10 business days, but your bank decides.' : '', why: state === 'voided' ? 'You cancelled the order.' : '', bye: state === 'voided',
  items: [{ kind: 'code', title: 'Spring menu', state: state === 'held' ? 'ready' : state === 'voided' ? 'cancelled' : 'done', held: false, link: '/qr/manage.php', label: 'Open', tax_cents: 58, cents: 495 }, { kind: 'pack', title: '+25 GB storage', state: state === 'held' ? 'ready' : state === 'voided' ? 'cancelled' : 'done', held: false, link: '/plans.php?listing=40', label: 'Plans', tax_cents: 0, cents: 295 }], ...extra });
const QUOTE = { subtotal_cents: 790, taxed: true, lines: [{ key: 'code:31', kind: 'go_code', title: 'Spring menu', cents: 495, note: '' }, { key: 'plan:12', kind: 'pack', title: '+25 GB storage', cents: 295, note: 'On Brew House\u2019s Core Partner plan: to Jan 9, then $2.95/month' }] };

async function api(route, st) {
  const url = new URL(route.request().url()); let b = {}; try { b = JSON.parse(route.request().postData() || '{}'); } catch (e) {}
  const ok = (d) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ ok: true, ...d }) });
  if (url.pathname === '/api/auth/session.php') return ok({ csrf_token: 't' });
  if (url.pathname === '/api/cart-move.php') return ok({ on: true, off: '', from: { type: 'user', id: 7 }, accounts: ACCTS });
  if (url.pathname === '/user/api/context.php') return ok({ current: { key: b.context } });
  if (url.pathname === '/api/qr.php') return route.fulfill({ status: 404, body: '' });
  if (url.pathname !== '/api/go-codes.php') return route.continue();
  const mine = { cart: { items: [] }, plans: [], lines: L(st.biz ? [{ key: 'plan:9', kind: 'plan', item: 'personal_plus', name: 'Personal Plus', cents: 495, per: 'a month', can }] : MINE), pay: { mock: true, test: true } };
  switch (b.action) {
    case 'status': return ok(mine);
    case 'lines': return ok({ lines: L(BIZ) });
    case 'wallet': return ok({ wallet: W, bill: BILL });
    case 'hold_quote': return ok({ quote: QUOTE });
    case 'hold_place': return ok({ hold: HOLD(st.result || 'held') });
    case 'hold_view': return ok({ hold: HOLD(st.result || 'held') });
    default: return ok(mine);
  }
}
const STATES = [
  { n: 'bizcart', ctx: 'entity:40', biz: true, hash: '' },
  { n: 'bizbilling', ctx: 'entity:40', biz: true, hash: '#billing' },
  { n: 'bizreview', ctx: 'entity:40', biz: true, hash: '#billing', go: ['review'] },
  { n: 'bizdone', ctx: 'entity:40', biz: true, hash: '#billing', go: ['review', 'place'] },
  { n: 'cancelled', ctx: 'entity:40', biz: true, hash: '#billing', go: ['review', 'place'], result: 'voided' },
  { n: 'switchacct', ctx: 'member', hash: '#switchacct' },
  { n: 'switchfree', ctx: 'member', hash: '#switchacct', pick: 1 },
  { n: 'switched', ctx: 'entity:40', biz: true, hash: '#billing', note: { html: '<b>Garage sale, samrivera-photos.com and +50 GB storage are now in Brew House\u2019s cart,</b> priced for its account. Personal Plus is waiting in your own cart.', id: 5, back: 'Garage sale, samrivera-photos.com and +50 GB storage', n: 3 } },
  { n: 'switchreview', ctx: 'entity:40', biz: true, hash: '#billing', go: ['review'] },
  { n: 'undone', ctx: 'member', hash: '#billing', note: { html: '<b>Garage sale, samrivera-photos.com and +50 GB storage are back in your cart,</b> at your prices.', id: 0 } },
];
const browser = await chromium.launch();
const errs = [];
for (const st of STATES) for (const w of [1280, 390]) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w > 500 ? 900 : 844 }, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => errs.push(st.n + '@' + w + ': ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errs.push(st.n + '@' + w + ' console: ' + m.text()); });
  await page.goto(base + '/__login?uid=7&ctx=' + encodeURIComponent(st.ctx));
  await page.route(/\/(api|user\/api)\//, (r) => api(r, st));
  if (st.note) await page.addInitScript((n) => sessionStorage.setItem('tvc-moved', JSON.stringify(n)), st.note);
  await page.goto(base + '/qr/cart.php?look=new' + st.hash, { waitUntil: 'networkidle' });
  await page.waitForTimeout(400);
  if (st.pick !== undefined) { await page.locator('input[name="tvc-ac"]').nth(st.pick + 1).check(); await page.waitForTimeout(200); }
  for (const g of st.go || []) {
    const btn = page.locator(w > 500 ? '#tvc-cosumb [data-next]' : '#tvc-cob');
    await btn.click(); await page.waitForTimeout(500);
  }
  await page.screenshot({ path: `${out}/${st.n}-${w}.png`, fullPage: true });
  if (w === 390) await page.screenshot({ path: `${out}/${st.n}-390-screen.png` });
  const sideways = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
  if (sideways) errs.push(st.n + '@' + w + ': sideways scroll');
  await ctx.close();
}
await browser.close();
console.log(errs.length ? errs.join('\n') : 'no page errors, no sideways scroll');
