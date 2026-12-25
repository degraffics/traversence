// #2445, design gate mockup: the pages and emails mockup.php wrote and the real FAQ page, at 1280 and 390, deviceScaleFactor 2. Checks the words and no sideways scroll.
//   node shots.mjs <html dir> <shots dir> <the copy's faq.php address>
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, out, faq] = process.argv.slice(2); let fails = 0;
const ok = (n, c, got) => { console.log((c ? 'PASS ' : 'FAIL ') + n + (c || got === undefined ? '' : ' — ' + JSON.stringify(got))); if (!c) fails++; };
const ST = 'Pending · Requester reply (Jason)', TURN = 'Its turn is over (Pending: Requester reply (Jason)', BRIEF = 'task #452 "Decision Brief to Jason: approve the playbooks draft"';
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' })).newPage();
  const flat = async (n) => ok(`${w} ${n}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), await p.evaluate(() => document.documentElement.scrollWidth));
  const open = async (f) => { await p.goto(`file://${dir}/${f}.html`); await p.waitForTimeout(150); };
  const text = (s) => p.locator(s).innerText();
  // the label sits above the captured part, outside the page's own markup; the phone's fixed Save bar is hidden in the shots only (it would cover the part being shown)
  const shot = async (sel, t, file, sels = [sel]) => {
    await p.addStyleTag({ content: '.st-sbar{display:none!important}*{transition:none!important}' }); await p.mouse.move(0, 0); await p.waitForTimeout(250); await flat(file);
    const r = await p.evaluate(([ss, t]) => {
      document.querySelectorAll('.mk').forEach((x) => x.remove());
      const rs = ss.map((s) => document.querySelector(s).getBoundingClientRect()), y = Math.min(...rs.map((r) => r.top)) + scrollY, e = Math.max(...rs.map((r) => r.bottom)) + scrollY;
      const d = document.createElement('div'); d.className = 'mk'; d.textContent = 'Mockup, sample data (#2445): ' + t;
      d.style.cssText = 'position:absolute;z-index:99;left:0;right:0;box-sizing:border-box;background:#3B5A6B;color:#fff;font:600 13px/18px Inter,sans-serif;padding:4px 10px;height:44px;display:flex;align-items:center;top:' + (y - 50) + 'px'; document.body.append(d); return { y, h: e - y };
    }, [sels, t]);
    await p.screenshot({ path: `${out}/${file}-${w}.png`, fullPage: true, clip: { x: 0, y: r.y - 50, width: w, height: r.h + 60 } });
  };
  const thread = async () => { if (!(await p.locator('#st-thread').evaluate((d) => d.open))) await p.locator('#st-thread > summary').click(); };
  const fold = async () => { await p.locator('#st-tasks tr.trow', { hasText: 'Decision Brief to Jason' }).locator('[data-st=tg]').click(); };
  const row = (n) => p.locator('#st-thread tr.hrow').nth(n).innerText();
  const shows = (s) => p.locator(s).evaluate((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && e.scrollWidth <= e.clientWidth + 1; });   // seen, and not cut

  // 1. the ticket waiting for Jason, as staff see it
  await open('waiting');
  if (w === 390) { ok('390 waiting: the status is whole in the header', await shows('.st-mh .chip') && (await text('.st-mh .chip')).replace(/\s+/g, ' ') === ST, await text('.st-mh .chip')); }
  else { const s = await p.locator('#st-status').evaluate((e) => { const c = document.createElement('canvas').getContext('2d'); c.font = getComputedStyle(e).font; return [e.selectedOptions[0].text, c.measureText(e.selectedOptions[0].text).width, e.clientWidth]; }); ok('1280 waiting: the status is whole in its control', s[0] === ST && s[1] + 24 < s[2], s); ok('1280 waiting: Status and Priority on one line', await p.evaluate(() => Math.abs(document.querySelector('#st-status').getBoundingClientRect().top - document.querySelector('#st-pri').getBoundingClientRect().top) < 3)); }
  const wt = await text('#st-wait'); ok(`${w} waiting: the line names the brief`, wt.includes('Waiting on: Requester reply (Jason), his answer to the CEO\'s brief, ' + BRIEF), wt);
  await shot('.st-t', 'the ticket waiting for Jason, as staff see it', 'waiting');
  await thread(); ok(`${w} waiting: its turn is over, and which is next`, (await row(0)).includes(TURN) && (await row(0)).includes('Next: TRV-20260105-00002.'), await row(0)); ok(`${w} waiting: why it went Pending`, (await row(1)).includes('nothing is approved until Jason answers'), await row(1));
  if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click();
  await shot('#st-thread', 'the thread: it goes Pending and why, its turn is over, which ticket is next', 'waiting-thread');

  // 2. the two greyed controls
  await open('waiting'); await fold();
  const run = p.locator('#st-tasks [data-st=trun]:visible'); ok(`${w} greyed: one Run is seen, greyed with its reason`, await run.count() === 1 && await run.isDisabled() && (await run.getAttribute('title')).startsWith('Only the CEO, the Project Manager and Jason'));
  ok(`${w} greyed: Run's reason is in words too`, (await text('#st-tasks')).includes('Run is greyed: only the CEO, the Project Manager and Jason (the Founder) can run the CEO\'s brief to Jason.'));
  const c = p.locator(w === 390 ? '[data-st=mvopen]' : '#st-status'); ok(`${w} greyed: the status control, with the way on`, await c.isDisabled() && (await c.getAttribute('title')).includes('The way on: Jason records his ruling'));
  ok(`${w} greyed: the way on is in words too`, (await text('#st-way')).includes('"The action is done" can\'t be used'));
  ok(`${w} greyed: no list offers this wait`, !(await p.locator('#mv-kind').innerHTML()).includes('Jason'));
  if (w === 1280) await shot('.r', 'the two greyed controls (Status, and Run on the brief) with their reasons, as staff see them', 'greyed', ['.st-top', '#st-tasks']);
  else { await shot('.st-mtop', 'the greyed Change status, and the way on', 'greyed-status', ['.st-mtop', '#st-wait']); await shot('#st-tasks', 'the greyed Run on the brief, its fold opened', 'greyed-run'); }

  // 3. Record ruling: on Jason's own login, on his login for someone else's words, and as staff
  await open('waiting-jason'); ok(`${w} Jason: Run is his to press`, await p.locator('#st-tasks [data-st=trun]').first().isEnabled());
  await p.locator('#st-wait [data-st=ruling]').click(); await p.locator('#rl-at').fill('2026-12-28T09:20'); await p.locator('#rl-text').fill('Yes, I approve the draft. Name the reply times in Billing too.'); await p.evaluate(() => document.activeElement.blur());
  ok(`${w} Jason: his own answer, no name to type`, (await text('#st-rl')).includes('this is your answer') && !(await p.locator('#rl-by').isVisible()) && (await p.locator('#rl-why').inputValue()) === "It answers the CEO's brief, task #452");
  await shot('#st-rl', 'Record ruling on Jason\'s own login', 'ruling', w === 390 ? ['#st-wait', '#st-rl'] : ['#st-rl']);
  if (w === 1280) await shot('#st-wait', 'what Jason sees on his own login', 'waiting-jason', ['.st-top', '#st-wait']);
  await p.locator('#rl-whose').selectOption('own_other'); ok(`${w} Jason, someone else's words: asks who, says it isn't his answer`, await p.locator('#rl-by').isVisible() && (await p.locator('#rl-by').inputValue()) === '' && (await text('#rl-note')).includes("It isn't your answer"));
  await p.locator('#rl-text').fill(''); await shot('#st-rl', 'Record ruling on his login, for someone else\'s words', 'ruling-other');
  await open('waiting'); if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar [data-st=ruling]').click(); } else await p.locator('.st-acts [data-st=ruling]').click();
  await p.locator('#rl-at').fill('2026-12-26T10:30'); await p.evaluate(() => document.activeElement.blur()); ok(`${w} staff: the form says it isn't his approval`, (await text('#rl-note')).includes("it isn't his approval, and the ticket still waits for him"));
  await shot('#st-rl', 'Record ruling as staff, passing his words on', 'ruling-staff');

  await open('relayed'); await thread(); const rl = await row(0);
  ok(`${w} relayed: who passed it on, not his approval, still waiting`, rl.includes('passed on by Sample staff') && rl.includes("it isn't Jason's approval, and the ticket still waits") && (await text('#st-wait')).includes('Requester reply (Jason)'), rl);
  ok(`${w} relayed: the time is the site's own element`, await p.locator('#st-thread tr.hrow').first().locator('td').nth(1).locator('time[data-tv-time]').count() === 1);
  if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click(); await shot('#st-thread', 'the thread after a ruling passed on by staff: it moves nothing', 'relayed-thread');
  await open('answered'); await thread(); ok(`${w} answered: back in the order, his words, his login`, (await row(0)).includes('Status Pending → Evaluating: The wait is over: Jason answered') && (await row(1)).includes('on his own login: "Yes, I approve the draft.'), [await row(0), await row(1)]);
  ok(`${w} answered: nothing waits on him now`, await p.locator('#st-wait').count() === 0 && !(await p.locator('.st-t').innerText()).includes(ST));
  if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click(); await shot('#st-thread', 'the thread after Jason\'s own ruling', 'answered-thread');
  await fold(); ok(`${w} answered: the task is queued, and says whose turn it is`, (await text('#st-tasks')).includes("CEO · Queued: the support queue is paused") && (await text('#st-tasks')).includes("It is TRV-20260105-00002's turn"));
  await shot('#st-tasks', 'the brief\'s task after his ruling, opened', 'answered-task');

  // 4. closed after 7 days
  for (const [f, t] of [['closed', 'closed after 7 days with no answer, as staff see it'], ['closed-jason', 'closed after 7 days with no answer, as Jason sees it']]) {
    await open(f); const n = await text('#st-closed7'); ok(`${w} ${f}: no answer, nothing approved, where Reopen leads`, n.includes('no answer came from Jason') && n.includes('Nothing was approved.') && n.includes('back to Diagnosing'), n);
    ok(`${w} ${f}: Reopen beside Record ruling, never "waiting on"`, await p.locator('#st-closed7 [data-st=reopen]').isEnabled() && await p.locator('#st-closed7 [data-st=ruling]').isEnabled() && !/Waiting on/.test(await text('.st-t')));
    await shot('.st-t', t, f, w === 1280 ? ['.st-top', '#st-closed7', '#st-tasks'] : ['.st-mh', '#st-closed7']);
  }
  await p.locator('#st-closed7 [data-st=ruling]').click(); const own = await text('#rl-note'); await p.locator('#rl-whose').selectOption('own_other'); const oth = await text('#rl-note'); await open('closed'); await p.locator('#st-closed7 [data-st=ruling]').click(); const rel = await text('#rl-note');
  ok(`${w} closed: the form never says the ticket still waits`, own.includes('once it is reopened') && ![own, oth, rel].some((x) => x.includes('still waits')) && rel.includes("it isn't his approval"), [own, oth, rel]);
  await p.locator('#st-closed7 [data-st=reopen]').click(); ok(`${w} closed: Reopen asks why in the site's own panel`, await p.locator('.tv-ask', { hasText: 'Why reopen it?' }).isVisible());
  await open('closed'); await thread(); ok(`${w} closed: the thread's note`, (await row(0)).includes('Status Pending → Closed: Closed: no reply: No answer came from Jason'), await row(0)); if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click();
  await shot('#st-thread', 'the thread: the one reminder at 2 days, the close at 7', 'closed-thread');

  // 5. the reminder, in the site's own plain-text email layout
  for (const [f, q, t] of [['email', 'The CEO asked: "approve the playbooks draft', 'the one reminder, 2 days after the brief'], ['email-tier5', 'escalated it: "may a business', 'the reminder for a Tier V question']]) {
    await open(f); const m = await text('#mail .t'); ok(`${w} ${f}: opens as set, quotes the question, one full link`, m.split('\n\n')[1].startsWith('Decision (nothing changes on the site yet)') && m.includes(q) && (m.match(/https:\/\/traversence\.com\/admin\/dashboard\/support\/5#st-wait/g) || []).length === 1, m);
    await shot('#mail', t, f);
  }

  // 6. the FAQ
  for (const [name, title, t] of [['faq-0080', 'who is it waiting on, and where is its Done-when', 'FAQ 0080'], ['faq-0120', 'which ticket gets the next turn', 'FAQ 0120']]) {
    await p.goto(faq); const q = p.locator('details', { has: p.locator('summary', { hasText: title }) }); ok(`${w} ${name}: one entry`, await q.count() === 1);
    await q.evaluate((d) => { d.open = true; d.id = 'mk-faq'; d.style.marginTop = '60px'; }); await shot('#mk-faq', t + ', as the FAQ page draws it', name);
  }
}
await b.close(); console.log(fails ? fails + ' FAILED' : 'all passed'); process.exit(fails ? 1 : 0);
