// #2456: the reminder's email as the mail server took it, and the support ticket page around it, in a real browser at 1280 and 390 (the files founder_remind.php writes; sample data).
//   node founder_remind.mjs <pages dir> [<shots dir>]
import { createRequire } from 'module';
import fs from 'fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, shots] = process.argv.slice(2); let fails = 0, n = 0;
const ok = (name, c, got) => { n++; if (!c) fails++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 600) : '')); };
const b = await chromium.launch(); if (shots) fs.mkdirSync(shots, { recursive: true });
const names = fs.readdirSync(dir).filter(f => f.endsWith('.html')).map(f => f.slice(0, -5));
for (const w of [1280, 390]) for (const name of names) {
  const p = await b.newPage({ viewport: { width: w, height: 900 }, deviceScaleFactor: shots ? 2 : 1 }); const errs = [], asked = [];
  p.on('pageerror', e => errs.push(String(e))); p.on('request', r => { if (/^https?:/.test(r.url())) asked.push(r.url()); }); await p.goto('file://' + dir + '/' + name + '.html');
  const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  if (name.startsWith('email')) {
    const g = await p.evaluate(() => { const a = [...document.querySelectorAll('a')], r = x => { const q = x.getBoundingClientRect(); return [q.left, q.right, q.height]; }, s = getComputedStyle(a[0]);
      const card = [...document.querySelectorAll('table')].map(t => t.getBoundingClientRect()).filter(q => q.width <= 481 && q.width > 200)[0]; const small = Math.min(...[...document.querySelectorAll('td,p,div,a,span')].filter(e => [...e.childNodes].some(c => c.nodeType === 3 && c.textContent.trim())).map(e => parseFloat(getComputedStyle(e).fontSize)));
      return { btn: r(a[0]), text: a[0].textContent.trim(), bg: s.backgroundColor, fg: s.color, links: a.length, card: card && [card.left, card.right, card.width], small, sheets: document.styleSheets.length, cls: document.querySelectorAll('[class]').length }; });
    ok(`${w} ${name}: the whole card is in view, nothing scrolls sideways, nothing is fetched`, over <= 0 && !!g.card && g.card[0] >= 0 && g.card[1] <= w && asked.length === 0, [over, g.card, asked]);
    ok(`${w} ${name}: one button, "Answer on the ticket", easy to tap; inline styles only; no text under 11px`, g.text === 'Answer on the ticket' && g.btn[0] >= 0 && g.btn[1] <= w && g.btn[2] >= 40 && g.links === 2 && g.sheets === 0 && g.cls === 0 && g.small >= 11, g);
  } else {
    ok(`${w} ${name}: no sideways scroll, no script error`, over <= 0 && !errs.length, [over, errs]);
    if (name === 'task' || name === 'task-jason') {
      const x = await p.evaluate(() => { const b = document.querySelector('[data-st="twd"][data-tid]'), all = [...document.querySelectorAll('[data-st="twd"]')].filter(e => !e.disabled || (e.title || '').includes('Jason')); const g = [...document.querySelectorAll('[data-st="twd"]')].find(e => e.disabled); return { off: g ? g.title : '', n: all.length, link: !!document.querySelector('a[href*="#st-wait"]'), text: document.body.textContent }; });
      ok(`${w} ${name}: the page says it waits on the CEO, and the ticket's address in the task is a link`, x.text.includes('Waiting on: the CEO, to tell Jason another way') && x.link, x.link);
      ok(`${w} ${name}: Withdraw is ${name === 'task' ? 'greyed, with its reason' : 'open to Jason'}`, name === 'task' ? /Jason/.test(x.off) : x.off === '', x.off);
    }
  }
  if (shots) await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: !name.startsWith('email') }); await p.close();
}
await b.close(); console.log(`\n${n - fails} of ${n} passed`); process.exit(fails ? 1 : 0);
