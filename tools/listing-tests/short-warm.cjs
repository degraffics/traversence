// #337 r1: Share from a folded ⋯ gives the trvgo.us link. short-link.js warms on ⋯ and the menu's Share, and tvShort.when()
// waits for a link not back yet (at most 1.5 s, then the long one). Run: node short-warm.cjs <root> (website/js/ under it).
const fs = require('fs'), vm = require('vm');
const path = require('path'); let root = process.argv[2].replace(/\/$/, ''); if (path.basename(root) === 'app') root = path.dirname(root);
const src = fs.readFileSync(root + '/website/js/short-link.js', 'utf8');
let ok = 0, bad = 0; const t = (n, c) => { console.log((c ? 'ok   ' : 'FAIL ') + n); c ? ok++ : bad++; };
const m = src.match(/var SEL = '([^']+)'/);
t('warms on ⋯ and the menu\'s Share', !!m && m[1].split(',').includes('.eg-more') && m[1].split(',').includes('[data-eg-share-m]') && m[1].split(',').includes('[data-eg-share]'));
let resolveFetch, calls = 0; const timers = [];
const win = { location: { href: 'https://traversence.com/listing/view.php?id=5' }, tvSafe: null };
const ctx = { window: win, location: win.location, URL, Promise, setTimeout: (f, ms) => { timers.push([f, ms]); return 0; },
  document: { readyState: 'complete', addEventListener() {}, querySelectorAll: () => [] },
  fetch: () => { calls++; return new Promise(r => { resolveFetch = () => r({ json: () => ({ ok: true, short: 'https://trvgo.us/a1' }) }); }); } };
vm.createContext(ctx); vm.runInContext(src, ctx);
const S = win.tvShort; const here = 'https://traversence.com/listing/view.php?id=5';
t('tvShort.when exists', typeof S.when === 'function');
(async () => {
  let got = null; S.when(here, u => { got = u; });
  t('not known yet: waits (no long link handed out at once)', got === null && calls === 1);
  resolveFetch(); await new Promise(r => setImmediate(r)); await new Promise(r => setImmediate(r));
  t('the short link once it comes', got === 'https://trvgo.us/a1');
  let n = 0; timers.forEach(([f]) => f()); S.when(here, u => { n++; got = u; });
  t('known: at once, and the timeout never answers twice', got === 'https://trvgo.us/a1' && n === 1);
  let late = null; S.when('https://traversence.com/x', u => { late = u; });
  timers.filter(([, ms]) => ms === 1500).slice(-1)[0][0]();
  t('never back: the long link after 1.5 s (Share still works)', late === 'https://traversence.com/x');
  console.log(`${ok} ok, ${bad} failed`); process.exit(bad ? 1 : 0);
})();
