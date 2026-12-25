// Opens every state of support-queue-2487.html at 1280 and 390 and reports what a reader would trip on.
// Run: node design/mockups/2487/check.mjs     Exit 1 when anything fails. Reuses tools/page-audit/design-rules.mjs.
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { readInPage, CONTRAST } from '../../../tools/page-audit/design-rules.mjs';
let chromium;
try { ({ chromium } = createRequire(import.meta.url)('playwright')); } catch { ({ chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright')); }
const here = path.dirname(fileURLToPath(import.meta.url));
const url = 'file://' + path.join(here, 'support-queue-2487.html') + '?bare';
const t0 = Date.now(), fails = {}, outside = new Set();
const add = (k, where, what) => { (fails[k] ??= []).push(`${where}: ${what}`); };
const note = { header: 0, inline: 0, folds: 0 };

/* runs in the page */
function look(phone) {
  const r = { small: [], targets: [], cut: [], header: 0, inline: 0, bar: '' };
  const seen = e => { if (!e.checkVisibility()) return false; const b = e.getBoundingClientRect(), c = getComputedStyle(e); return b.width > 0 && b.height > 0 && c.visibility !== 'hidden' && !e.closest('.vh,.skip'); };
  const name = e => (e.textContent.trim() || e.getAttribute('aria-label') || e.tagName).slice(0, 50);
  const w = document.createTreeWalker(document.getElementById('app'), NodeFilter.SHOW_TEXT);
  for (let n; (n = w.nextNode());) {
    if (!n.data.trim()) continue;
    const e = n.parentElement; if (!seen(e) || e.closest('svg,script')) continue;
    if (parseFloat(getComputedStyle(e).fontSize) < 12) r.small.push(name(e));
    // a word split over two lines
    for (const m of n.data.matchAll(/[A-Za-z0-9']{2,}/g)) {
      if (e.closest('.ev')) break; // raw record lines may break inside a path
      const g = document.createRange(); g.setStart(n, m.index); g.setEnd(n, m.index + m[0].length);
      if (new Set([...g.getClientRects()].filter(q => q.width > 0.5).map(q => Math.round(q.top))).size > 1) r.cut.push('split: ' + m[0]);
    }
    // text clipped by its own box
    for (let p = e; p && p.id !== 'app'; p = p.parentElement) {
      if (['hidden', 'clip'].includes(getComputedStyle(p).overflowX) && p.scrollWidth > p.clientWidth + 1 && !p.closest('.fr') && !p.matches('select')) { r.cut.push('clipped: ' + name(e)); break; }
    }
  }
  for (const s of document.querySelectorAll('#app select')) { // the chosen words must fit the box
    if (!seen(s)) continue; const c = getComputedStyle(s), x = document.createElement('canvas').getContext('2d'); x.font = c.font;
    if (x.measureText(s.selectedOptions[0]?.text || '').width > s.clientWidth - parseFloat(c.paddingLeft) - 18) r.cut.push('select: ' + s.selectedOptions[0].text);
  }
  for (const e of document.querySelectorAll('#app a[href],#app button,#app select,#app textarea,#app summary,#app input')) {
    if (!seen(e)) continue; const box = e.matches('input') && e.closest('label') || e, b = box.getBoundingClientRect(), min = e.closest('.bar') ? 44 : 30;
    if (Math.min(b.width, b.height) >= min - 0.5) continue;
    if (e.closest('.fr')) { r.header++; continue; }
    r.targets.push(`${name(e)} ${Math.round(b.width)}x${Math.round(b.height)}`);
  }
  const bar = document.querySelector('.bar');
  if (phone && bar && seen(bar)) {
    scrollTo(0, 1e6); const last = [...document.querySelectorAll('#content *')].filter(seen).reduce((m, e) => Math.max(m, e.getBoundingClientRect().bottom), 0);
    if (last > bar.getBoundingClientRect().top) r.bar = `last content ends ${Math.round(last - bar.getBoundingClientRect().top)}px under the bar`;
    scrollTo(0, 0);
  }
  return r;
}
const wide = () => document.documentElement.scrollWidth - innerWidth;

const browser = await chromium.launch();
const p0 = await browser.newPage(); await p0.goto(url);
const states = await p0.evaluate(() => Object.keys(S)); await p0.close();
const jobs = states.flatMap(s => [[s, 1280], [s, 390]]); const total = jobs.length;

async function one([s, w]) {
  const at = `${s} ${w}`, phone = w === 390;
  const ctx = await browser.newContext({ viewport: { width: w, height: phone ? 844 : 900 }, timezoneId: 'UTC', reducedMotion: 'reduce' });
  const p = await ctx.newPage();
  p.on('request', q => { if (!/^(file|data|blob):/.test(q.url())) { outside.add(q.url()); add('outside requests', at, q.url()); } });
  p.on('pageerror', e => add('script errors', at, e.message));
  await p.goto(url + '#' + s); await p.evaluate(() => document.fonts.ready);
  // Tab: the skip link first, then the content, and focus can be seen
  await p.keyboard.press('Tab');
  if (!await p.evaluate(() => document.activeElement.matches('.skip') && document.activeElement.getBoundingClientRect().top >= 0)) add('keyboard', at, 'the first Tab is not a visible "Skip to content"');
  await p.keyboard.press('Enter'); await p.keyboard.press('Tab');
  const f = await p.evaluate(() => { const e = document.activeElement, c = getComputedStyle(e); return { in: !!e.closest('#content'), ring: c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) >= 2 }; });
  if (!f.in) add('keyboard', at, 'Tab after the skip link does not land in the content');
  if (!f.ring) add('keyboard', at, 'focus is not visible');
  await p.evaluate(() => { document.activeElement.blur(); scrollTo(0, 0); });
  for (const pass of ['as opened', 'every fold open']) {
    if (pass !== 'as opened') note.folds += await p.evaluate(() => { let n = 0; document.querySelectorAll('#content details:not(.hm)').forEach(d => { d.open = true; n++; }); document.querySelectorAll('#content .ev[hidden],#content tr.d[hidden]').forEach(e => { e.hidden = false; n++; }); return n; });
    const x = await p.evaluate(wide); if (x > 0) add('sideways scroll', `${at}, ${pass}`, x + 'px');
    const r = await p.evaluate(look, phone);
    r.small.forEach(v => add('text under 12px', at, v)); r.cut.forEach(v => add('text cut mid-word', `${at}, ${pass}`, v)); r.targets.forEach(v => add('targets under 30px', at, v));
    if (r.bar) add('bar covering content', at, r.bar);
    if (pass === 'as opened') note.header += r.header;
    const d = await p.evaluate(readInPage, { phone, admin: true, palette: [], typeMin: 12, contrast: CONTRAST, third: [] });
    if (d.contrast) add('contrast', `${at}, ${pass}`, `${d.contrast} (${JSON.stringify(d.eg?.contrast ?? '').slice(0, 160)})`);
    if (d.emoji) add('emoji', at, `${d.emoji} (${JSON.stringify(d.eg?.emoji ?? '')})`);
  }
  // header menus and a greyed button's reason must stay on the page too
  const menus = await p.locator('#content .hm').count();
  if (!phone) for (let k = 0; k < menus; k++) { await p.evaluate(k => document.querySelectorAll('.hm').forEach((h, j) => { h.open = j === k; }), k); const x = await p.evaluate(wide); if (x > 0) add('sideways scroll', `${at}, column menu ${k + 1}`, x + 'px');
    if (await p.evaluate(k => { const m = document.querySelectorAll('.hm')[k].lastElementChild, b = m.getBoundingClientRect(); return [...m.children].some(c => c.getBoundingClientRect().right > b.right); }, k)) add('text cut mid-word', at, `column menu ${k + 1} spills out of its box`); }
  const said = await p.evaluate(() => { const b = [...document.querySelectorAll('#content [data-why]')].find(e => e.getClientRects().length); if (!b) return true; b.click(); return !!document.querySelector('.why.tmp')?.getClientRects().length; });
  if (!said) add('greyed without a reason', at, 'a tap shows nothing');
  await ctx.close();
}
await Promise.all(Array.from({ length: 6 }, async () => { for (let j; (j = jobs.shift());) await one(j); }));
await browser.close();

console.log(`${states.length} states at 1280 and 390 (${total} pages), each as opened and with every fold open (${note.folds} folds)`);
let bad = 0;
for (const k of ['sideways scroll', 'text under 12px', 'contrast', 'targets under 30px', 'emoji', 'text cut mid-word', 'bar covering content', 'keyboard', 'greyed without a reason', 'outside requests', 'script errors']) {
  const v = [...new Set(fails[k] ?? [])]; bad += v.length; console.log(`${v.length ? 'FAIL' : 'ok  '} ${k}: ${v.length}`); v.slice(0, 12).forEach(x => console.log('       ' + x));
}
console.log(`Not counted: ${note.header} targets under 30px in the admin frame, which this ticket doesn't change`);
console.log(`${bad ? bad + ' to fix' : 'All pass'}, ${((Date.now() - t0) / 1000).toFixed(1)} s`);
process.exit(bad ? 1 : 0);
