// #2427, design gate mockup: the pages mockup.php wrote and the real FAQ page, at 1280 and 390, deviceScaleFactor 2. Checks the words and no sideways scroll.
//   node shots.mjs <html dir> <shots dir> <the copy's faq.php address>
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, out, faq] = process.argv.slice(2); let fails = 0;
const ok = (n, c, got) => { console.log((c ? 'PASS ' : 'FAIL ') + n + (c || got === undefined ? '' : ': ' + JSON.stringify(got))); if (!c) fails++; };
const b = await chromium.launch();
const label = (p, sel, t) => p.evaluate(([s, t]) => { document.querySelectorAll('.mk').forEach((x) => x.remove()); const d = document.createElement('div'); d.className = 'mk'; d.textContent = 'Built page, sample data (#2427): ' + t; d.style.cssText = 'position:absolute;z-index:99;pointer-events:none;left:0;right:0;box-sizing:border-box;background:#3B5A6B;color:#fff;font:600 13px/18px Inter,sans-serif;padding:4px 10px;height:44px;display:flex;align-items:center'; const r = document.querySelector(s).getBoundingClientRect(); d.style.top = (r.top + scrollY - 50) + 'px'; document.body.append(d); }, [sel, t]);
const shot = async (p, sel, t, file, w) => {
  await p.addStyleTag({ content: '.st-sbar{display:none!important}*{transition:none!important}' }); await p.waitForTimeout(250);   // the phone's fixed Save bar would cover the part being shown; nothing in it changes
  await p.evaluate((s) => { const l = document.querySelector('.st-t > .l'); if (l) l.style.visibility = s === '#st' || innerWidth < 768 ? '' : 'hidden'; }, sel);   // a part's shot: the left column would be cut across
  await label(p, sel, t);
  ok(`${w} ${file}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  const r = await p.evaluate((s) => { const r = document.querySelector(s).getBoundingClientRect(); return { y: r.top + scrollY, h: r.height }; }, sel);
  await p.screenshot({ path: `${out}/${file}-${w}.png`, fullPage: true, clip: { x: 0, y: r.y - 50, width: w, height: r.h + 60 } });
};
const open = async (p, sel, on = true) => { const d = p.locator(sel); if (await d.count() && (await d.evaluate((x) => x.open)) !== on) await d.evaluate((x, on) => { x.open = on; }, on); };
const lines = (p) => p.locator('#st-thread tr.hrow:visible').allInnerTexts();
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' })).newPage();
  const go = async (n) => { await p.goto(`file://${dir}/${n}.html`); await p.waitForTimeout(150); await open(p, '#st-sum'); };
  const badge = () => p.locator(w === 390 ? '.st-mh' : '#st-sum').innerText();
  await go('before'); await open(p, '#st-thread'); ok(`${w} before: waits on Jason`, (await p.locator('#st-wait').innerText()).includes('Jason')); await shot(p, '#st', 'BEFORE, as live shows it now', 'before', w);
  // the whole ticket as it opens
  await go('taken-back'); await open(p, '#st-thread'); const seen = await lines(p);
  ok(`${w} taken back: Tier I, waits on the Project Manager`, (await p.locator('#st-tierv').innerText()) === 'I' && (await p.locator('#st-wait').innerText()).startsWith('Waiting on: The Project Manager') && !(await p.locator('#st-wait').innerText()).includes('Jason'));
  ok(`${w} taken back: the tier line is the newest shown, before Show all`, seen[0].includes('Tier V → I, set by the system') && seen.length === (w === 390 ? 1 : 3), seen);
  await shot(p, '#st', 'the tier taken back, the ticket as it opens', 'ticket', w);
  await shot(p, '#st-thread', w === 390 ? 'thread opened, before Show all (newest line)' : 'thread as it opens, before Show all (newest 3)', 'thread-newest', w);
  await open(p, '#st-thread', false);
  if (w === 390) { const fit = await p.locator('#st-thread .latest').evaluate((e) => { const r = document.createRange(), n = e.firstChild, R = e.getBoundingClientRect().right; let i = 0; for (; i < n.length; i++) { r.setStart(n, i); r.setEnd(n, i + 1); if (r.getBoundingClientRect().right > R) break; } return n.data.slice(0, i); }); console.log('     folded, what fits: ' + fit); ok('390 folded: the change and who are readable', fit.startsWith('Latest: Tier V → I, set by the system'), fit); }
  await shot(p, '#st-thread', 'thread folded', 'thread-folded', w); await open(p, '#st-thread');
  await p.locator('#st-thread [data-st=all]:visible').click(); const all = await lines(p);
  ok(`${w} thread open: three withdrawals, each with Undo`, all.filter((x) => x.includes('superseded:') && /undo/i.test(x)).length === 3, all); await shot(p, '#st-thread', 'the tier taken back, thread open (Show all)', 'thread-open', w);
  await open(p, '#st-tasks'); await open(p, '#st-tleft'); for (const g of await p.locator('#st-tleft [data-st=tg]').all()) await g.click();
  await shot(p, '#st-tasks', 'the withdrawn tasks, their fold opened', 'tasks', w);
  await go('once'); await open(p, '#st-thread'); ok(`${w} once: "raised it once"`, (await lines(p))[0].includes('Tier II → I, set by the system: the old clock rule had raised it once, only')); await shot(p, '#st-thread', 'one raise only, before Show all', 'once', w);
  await go('question'); await open(p, '#st-thread'); const q = await lines(p);
  ok(`${w} question: asked of the Project Manager at Tier I`, q.join(' ').includes("(Tier I: decided here, never sent to Jason)") && q.join(' ').includes('Project Manager'), q);
  if (w === 1280) ok('1280 question: the tier line is still in the newest 3', q.some((x) => x.includes('Tier V → I, set by the system')), q);
  await open(p, '#st-tasks'); const tr = p.locator('#st-tasks > table [data-st=tg]').last(); await tr.click(); await shot(p, '#st', 'at its turn, the question goes to the Project Manager', 'question', w);
  await p.goto(faq); const e = p.locator('details', { has: p.locator('summary', { hasText: 'How long can a support ticket sit in one status' }) }); ok(`${w} faq: one entry, with the sentence`, await e.count() === 1 && (await e.textContent()).includes('the site takes those raises back'));
  await e.evaluate((d) => { d.open = true; d.id = 'mk-faq'; d.style.marginTop = '60px'; }); await shot(p, '#mk-faq', 'the FAQ answer, one sentence added', 'faq', w);
}
await b.close(); console.log(fails ? fails + ' FAILED' : 'all passed'); process.exit(fails ? 1 : 0);
