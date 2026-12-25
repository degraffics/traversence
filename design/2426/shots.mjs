// #2426, design gate mockup: the pages mockup.php wrote and the real FAQ page, at 1280 and 390, deviceScaleFactor 2. Checks the words and no sideways scroll.
//   node shots.mjs <html dir> <shots dir> <the copy's faq.php address>
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, out, faq] = process.argv.slice(2); let fails = 0;
const ok = (n, c, got) => { console.log((c ? 'PASS ' : 'FAIL ') + n + (c || got === undefined ? '' : ' — ' + JSON.stringify(got))); if (!c) fails++; };
const b = await chromium.launch();
// the label goes above the captured part, outside the page's own markup
const label = (p, sel, t) => p.evaluate(([s, t]) => { document.querySelectorAll('.mk').forEach((x) => x.remove()); const d = document.createElement('div'); d.className = 'mk'; d.textContent = 'Mockup, sample data (#2426): ' + t; d.style.cssText = 'position:absolute;z-index:99;left:0;right:0;box-sizing:border-box;background:#3B5A6B;color:#fff;font:600 13px/18px Inter,sans-serif;padding:4px 10px;height:44px;display:flex;align-items:center'; const r = document.querySelector(s).getBoundingClientRect(); d.style.top = (r.top + scrollY - 50) + 'px'; document.body.append(d); }, [sel, t]);
const shot = async (p, sel, t, file, w) => {
  await label(p, sel, t); const r = await p.evaluate((s) => { const r = document.querySelector(s).getBoundingClientRect(); return { y: r.top + scrollY, h: r.height }; }, sel);
  await p.addStyleTag({ content: '.st-sbar{display:none!important}*{transition:none!important}' }); await p.waitForTimeout(250);   // the phone's fixed Save bar would cover the part being shown; nothing in it changes
  await p.screenshot({ path: `${out}/${file}-${w}.png`, fullPage: true, clip: { x: 0, y: r.y - 50, width: w, height: r.h + 60 } });
};
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' })).newPage();
  const flat = async (n) => ok(`${w} ${n}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  for (const [f, words, t] of [['finished', 'Its turn is over (Resolved)', 'a finished ticket\'s thread'], ['next', "It is this ticket's turn", 'the next ticket\'s thread'], ['pending', 'Its turn is over (Pending: Requester reply', 'a turn ended by Pending']]) {
    await p.goto(`file://${dir}/${f}.html`); await p.waitForTimeout(150); const th = p.locator('#st-thread');
    if (w === 390) {
      if (await th.evaluate((d) => d.open)) await p.locator('#st-thread > summary').click();
      const l = p.locator('#st-thread .latest'); const seen = await l.evaluate((e) => { const r = document.createRange(), n = e.firstChild, R = e.getBoundingClientRect().right; let i = 0; for (; i < n.length; i++) { r.setStart(n, i); r.setEnd(n, i + 1); if (r.getBoundingClientRect().right > R) break; } return n.data.slice(0, i); });
      console.log(`     390 ${f}, folded, what fits: ${seen}`);
      ok(`390 ${f}: folded, the first words carry the meaning`, seen.startsWith('Latest: ' + words.slice(0, 24)), seen); await flat(f + ' folded');
      await shot(p, '#st-thread', t + ', folded', f + '-folded', w); await p.locator('#st-thread > summary').click();
    }
    const all = p.locator('#st-thread [data-st=all]:visible'); if (await all.count()) await all.click();
    ok(`${w} ${f}: the newest line has the words`, (await p.locator('#st-thread tr.hrow').first().innerText()).includes(words)); await flat(f);
    await shot(p, '#st-thread', t, f, w);
  }
  await p.goto(`file://${dir}/held.html`); await p.waitForTimeout(150);
  if (!(await p.locator('#st-tasks').evaluate((d) => d.open))) await p.locator('#st-tasks > summary').click();
  for (const g of await p.locator('#st-tasks [data-st=tg]').all()) await g.click();
  const tx = await p.locator('#st-tasks').innerText();
  ok(`${w} held: names the TRV- number, no internal id`, tx.includes("a builder lane). It is TRV-20260105-00001's turn; this ticket's tasks run by themselves when its turn comes.") && !/ticket #\d/.test(tx), tx); await flat('held');
  await shot(p, '#st-tasks', 'a held ticket\'s tasks, opened', 'held', w);
  await p.goto(`file://${dir}/next.html`); await p.waitForTimeout(150);   // the next ticket's own task, before it is sent
  if (!(await p.locator('#st-tasks').evaluate((d) => d.open))) await p.locator('#st-tasks > summary').click();
  await p.locator('#st-tasks [data-st=tg]').first().click(); const nt = await p.locator('#st-tasks').innerText();
  ok(`${w} next, its task: starting, no pause reason`, nt.includes('Support agent · Queued: starting') && !nt.includes('paused'), nt); await flat('next task');
  await shot(p, '#st-tasks', 'the next ticket\'s task, before it is sent', 'next-task', w);
  for (const [name, title, text] of [['faq', 'which ticket gets the next turn', 'the new FAQ entry'], ['faq-0080', 'who is it waiting on, and where is its Done-when', 'FAQ 0080, one phrase changed']]) {
  await p.goto(faq); const q = p.locator('details', { has: p.locator('summary', { hasText: title }) }); ok(`${w} ${name}: one entry`, await q.count() === 1);
  await q.evaluate((d) => { d.open = true; d.id = 'mk-faq'; d.style.marginTop = '60px'; }); await flat(name); await shot(p, '#mk-faq', text + ', as the FAQ page draws it', name, w);
  }
}
await b.close(); console.log(fails ? fails + ' FAILED' : 'all passed'); process.exit(fails ? 1 : 0);
