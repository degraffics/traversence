// #2456 release 2a: the pages mockup.php wrote and the real FAQ page, at 1280 and 390, deviceScaleFactor 2. Checks the words, that nothing is cut off, and no sideways scroll.
//   node shots.mjs <html dir> <shots dir> <the copy's faq.php address>
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, out, faq] = process.argv.slice(2); let fails = 0;
const ok = (n, c, got) => { console.log((c ? 'PASS ' : 'FAIL ') + n + (c || got === undefined ? '' : ' — ' + JSON.stringify(got))); if (!c) fails++; };
const b = await chromium.launch(), LINK = 'https://traversence.com/admin/dashboard/support/5#st-wait', DEL = 'In his Pulse; email accepted by the mail server.', ONLY = 'The site sends no other reminder for this question.', W = 'the CEO\'s brief (task #503)';
for (const w of [1280, 390]) {
  const p = await (await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 2, timezoneId: 'America/Phoenix', locale: 'en-US' })).newPage();
  const open = async (f) => { await p.goto(`file://${dir}/${f}.html`); await p.waitForTimeout(200); };
  const shot = async (sels, t, file) => {
    await p.addStyleTag({ content: '.st-sbar{display:none!important}*{transition:none!important}' }); await p.mouse.move(0, 0); await p.waitForTimeout(250);
    const sw = await p.evaluate(() => document.documentElement.scrollWidth); ok(`${w} ${file}: no sideways scroll`, sw <= w, sw);
    const cut = await p.evaluate((ss) => ss.flatMap((s) => { const r = document.querySelector(s); return [r, ...r.querySelectorAll('*')]; }).filter((e) => e.offsetParent && !['INPUT', 'SELECT', 'TEXTAREA', 'svg', 'path'].includes(e.tagName) && (e.scrollWidth > e.clientWidth + 1) && getComputedStyle(e).overflowX !== 'visible' || (e.getBoundingClientRect && e.offsetParent && e.getBoundingClientRect().right > innerWidth + 1)).map((e) => (e.closest('.tn') ? 'in-tn' : '') + e.className + ':' + (e.textContent || '').slice(0, 50)), sels);
    const bad = cut.filter((x) => !/^tn|^in-tn|^latest|^st-sj|^t:/.test(x)); ok(`${w} ${file}: nothing cut off (task rows on the phone and "Latest" are live's one-line cuts)`, bad.length === 0, bad);
    const r = await p.evaluate(([ss, t]) => { document.querySelectorAll('.mk').forEach((x) => x.remove()); const rs = ss.map((s) => document.querySelector(s).getBoundingClientRect()), y = Math.min(...rs.map((r) => r.top)) + scrollY, e = Math.max(...rs.map((r) => r.bottom)) + scrollY;
      const d = document.createElement('div'); d.className = 'mk'; d.textContent = 'Mockup, sample data (#2456): ' + t; d.style.cssText = 'position:absolute;z-index:99;left:0;right:0;box-sizing:border-box;background:#3B5A6B;color:#fff;font:600 13px/18px Inter,sans-serif;padding:4px 10px;height:44px;display:flex;align-items:center;top:' + (y - 50) + 'px'; document.body.append(d); return { y, h: e - y }; }, [sels, t]);
    await p.screenshot({ path: `${out}/${file}-${w}.png`, fullPage: true, clip: { x: 0, y: r.y - 50, width: w, height: r.h + 60 } });
  };
  const norm = (x) => x.replace(/\s+/g, ' ').toLowerCase(), has = (n, t, ...xs) => ok(`${w} ${n}`, xs.every((x) => norm(t).includes(norm(x))), [xs.filter((x) => !norm(t).includes(norm(x))), t.slice(0, 1500)]);
  const all = async () => { if (!(await p.locator('#st-thread').evaluate((d) => d.open))) await p.locator('#st-thread > summary').click(); if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click(); };
  // nothing on any page speaks of a close by itself or a date for it
  const clean = async (f) => { const x = await p.locator('.st-t').evaluate((e) => { const c = e.cloneNode(true); c.querySelectorAll('script,style').forEach((x) => x.remove()); return c.textContent.replace(/Jason has approved the draft/g, ''); }); /* the sample's Done-when */ const m = x.match(/7 days|closing date|closes on|close by itself|Jason (has )?approved/i); ok(`${w} ${f}: no closing date, no approval in his name`, !m, m); };

  for (const [f, t, ...xs] of [['email', 'the reminder for a CEO\'s brief', 'Decide: Approve the playbooks draft as the Done-when asks? (reminder) · Traversence', 'The CEO asks: "Approve the playbooks draft (claude-docs/', LINK], ['email-tier5', 'the reminder for a Tier V question with no brief', 'Only you can decide it (Tier V). The question, as the Project Manager escalated it: "May a business', 'Your ruling closes the question.'], ['email-two', 'the reminder when a second brief waits too', 'The ticket also waits for your answer to task #452. It has its own reminder.']]) {
    await open(f); const x = await p.locator('#mail').innerText(); has(`${f}: its words`, x, ...xs, 'has waited for your answer since Dec', 'MST', 'A reply to this email moves nothing.', 'Nothing is approved until you record your answer there. This is the only reminder for this question.'); ok(`${w} ${f}: opens as R20 sets`, (await p.locator('#mail .t').innerText()).split('\n\n')[1].startsWith('Decision (nothing changes on the site yet)')); await shot(['#mail'], t, f);
  }
  for (const [f, t, ...xs] of [
    ['thread-sent', 'the thread: sent', `Reminder sent to Jason: ${W} has waited for his answer since 12/25/26 8:04 AM`, DEL, ONLY],
    ['thread-two', 'the thread: two briefs, one reminder each', 'the CEO\'s brief (task #452) has waited', `${W} has waited`],
    ['thread-tier5', 'the thread: sent, a Tier V question', 'the question on this ticket has waited for his ruling since'],
    ['thread-held', 'the thread: held, not delivered yet', `The reminder to Jason about ${W} is not delivered yet: its email is held (Paused by message control: this kind). It is in his Pulse. The site tries the email again by itself until 12/27/26 8:35 AM`, 'If it still hasn\'t gone then, the CEO gets a task to tell him another way.'],
    ['thread-held-sent', 'the thread: held, then it went', 'has now gone. ' + DEL],
    ['thread-held-task', 'the thread: held past the time allowed, so the CEO has a task', 'its email was still held after 30 minutes, the time allowed', 'The CEO has task #504, to tell him another way.'],
    ['thread-failed', 'the thread: the first send failed', 'was not delivered: its email failed', 'The site sends it once more.'],
    ['thread-resent', 'the thread: failed once, then sent again', 'was sent once more, and this one was delivered. ' + DEL],
    ['thread-task', 'the thread: failed twice, so the CEO has a task', 'its email failed twice', 'The site doesn\'t try it again. The CEO has task #504, to tell him another way.', 'The wait is over for now: The system added a task (#504).'],
    ['thread-told', 'the thread: the CEO told him another way', `The CEO told Jason in chat, 12/27/26 9:10 AM MST, that ${W} waits for him.`, '(by the CEO\'s record; not checked by code). He was told; this is not his answer.', 'Status Escalated → Pending'],
    ['thread-told-message', 'the thread: the CEO told him by a message the site sent', 'Reference: message tell-jason-5-503. ' + DEL],
    ['thread-hand', 'the thread: the CEO\'s reminder by hand counts', 'by the CEO, by hand (message support-remind:5:503:812)', 'It counts as the one reminder'],
    ['thread-hand-not', 'the thread: the CEO\'s message was not delivered, so the site sends its own', 'It doesn\'t count, so the site sends its own reminder', 'Reminder sent to Jason: ' + W]]) {
    await open(f); await all(); has(`${f}: its words`, await p.locator('#st-thread').innerText(), ...xs); await clean(f); await shot(['#st-thread'], t, f);
  }
  for (const [f, t, staff] of [['ceo-task', 'the CEO\'s task, as staff see it', true], ['ceo-task-jason', 'the CEO\'s task, on Jason\'s own login', false]]) {
    await open(f); const r = p.locator('#st-tasks tr.trow', { hasText: 'Tell Jason another way' }); await r.locator('[data-st=tg]').click(); const d = p.locator('#st-tasks tr.tdet:not([hidden])'), wd = d.locator('[data-st=twd]');
    has(`${f}: what it asks`, w === 390 ? await d.innerText() : await r.innerText(), 'was not delivered. Tell him it waits for his answer on ' + LINK, 'how, when (UTC) and a reference'); ok(`${w} ${f}: Withdraw ${staff ? 'greyed, with its reason' : 'open to him'}`, (await wd.isDisabled()) === staff && (await d.innerText()).includes('Only Jason (the Founder) can withdraw this task while his reminder is undelivered.') === staff); await clean(f); await shot(['#st-tasks'], t, f);
    if (staff) { await open(f); await shot([w === 390 ? '.st-mh' : '.st-top', '#st-wait'], 'the top of the page while the CEO has the task', 'ceo-task-top'); has('top: what it waits on', await p.locator('#st-wait').innerText(), 'Waiting on: task #504, which runs when this ticket\'s turn comes'); }
  }
  await open('settings'); await p.evaluate(() => { const k = [...document.querySelectorAll('.cm-k')].filter((x) => /decision still waiting|Founder ruling for you|A Critical ticket/.test(x.textContent)); const d = document.createElement('div'); d.id = 'mk-set'; k[0].before(d); k.forEach((x) => d.append(x)); });
  has('settings: the row', await p.locator('#mk-set').innerText(), 'A decision still waiting for you', 'One reminder for each question on a support ticket', 'This one always comes by email: a ticket is waiting for you.'); await shot(['#mk-set'], 'the notice settings: the new row between two live ones', 'settings');
  for (const [name, title, t, ...xs] of [['faq-0080', 'who is it waiting on, and where is its Done-when', 'FAQ 0080', 'After 2 days, the site sends Jason one reminder', 'A timed close for this wait is coming.'], ['faq-0020', 'How long can a support ticket sit', 'FAQ 0020 (its second entry; the first is live\'s)', 'after 2 days the site sends him one reminder for each question'], ['faq-0930', 'How does the Founder hear about', 'FAQ 030/0930', 'It sends the things below, each once except where this says otherwise.', 'a reply to that email moves nothing']]) {
    await p.goto(faq); const q = p.locator('details', { has: p.locator('summary', { hasText: title }) }); ok(`${w} ${name}: one entry`, await q.count() === 1, await q.count()); await q.evaluate((d) => { d.open = true; d.id = 'mk-faq'; d.style.marginTop = '60px'; for (let x = d.parentElement; x; x = x.parentElement) if (x.tagName === 'DETAILS') x.open = true; }); const x = await q.innerText(); has(`${name}: its words`, x, ...xs); await shot(['#mk-faq'], t + ', as the FAQ page draws it', name);
  }
}
await b.close(); console.log(fails ? fails + ' FAILED' : 'all passed'); process.exit(fails ? 1 : 0);
