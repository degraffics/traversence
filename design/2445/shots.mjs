// #2445, design gate mockup: the pages and emails mockup.php wrote and the real FAQ page, at 1280 and 390, deviceScaleFactor 2. Checks the words and no sideways scroll.
//   node shots.mjs <html dir> <shots dir> <the copy's faq.php address> [first]
import { createRequire } from 'module'; const { chromium } = createRequire(import.meta.url)('playwright');
const [dir, out, faq, only] = process.argv.slice(2); let fails = 0;
const ok = (n, c, got) => { console.log((c ? 'PASS ' : 'FAIL ') + n + (c || got === undefined ? '' : ' — ' + JSON.stringify(got))); if (!c) fails++; };
const ST = 'Pending · Requester reply (Jason)', TURN = 'Its turn is over (Pending: Requester reply (Jason)', BRIEF = 'task #452 "approve the playbooks draft"', LINK = 'https://traversence.com/admin/dashboard/support/5#st-wait', ASKS = 'The CEO asks: "Approve the playbooks draft as the Done-when asks?';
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
  const all = async () => { await thread(); if (w === 390) await p.locator('#st-thread [data-st=all]:visible').click(); };
  const thread = async () => { if (!(await p.locator('#st-thread').evaluate((d) => d.open))) await p.locator('#st-thread > summary').click(); };
  const fold = async () => { await p.locator('#st-tasks tr.trow', { hasText: 'Decision Brief to Jason' }).locator('[data-st=tg]').click(); };
  const row = (n) => p.locator('#st-thread tr.hrow').nth(n).innerText();
  const shows = (s) => p.locator(s).evaluate((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && e.scrollWidth <= e.clientWidth + 1; });   // seen, and not cut

  const low = (x) => x.toLowerCase();   // the site's buttons are drawn in capitals
  const has = (n, t, ...xs) => ok(`${w} ${n}`, xs.every((x) => low(t).includes(low(x))), [xs.filter((x) => !low(t).includes(low(x))), t]);
  const mark = ['.st-top', '#st-wait'], top = w === 390 ? ['.st-mh', '#st-wait'] : mark, box = async (f, t, more = []) => shot('#st-wait', t, f, [...top, ...more]);
  const openRuling = async () => { if (await p.locator('#st-wait [data-st=ruling]').count()) await p.locator('#st-wait [data-st=ruling]').click(); else if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar [data-st=ruling]').click(); } else await p.locator('.st-acts [data-st=ruling]').click(); await p.evaluate(() => document.activeElement.blur()); };
  const formShot = (f, t) => shot('#st-rl', t, f, w === 390 ? ['#st-wait', '#st-rl'] : ['#st-rl']);
  const save = async () => { await p.locator('[data-st=rlapply]').click(); await p.waitForTimeout(150); };

  const faqs = async (list) => { for (const [name, title, t] of list) {
    await p.goto(faq); const q = p.locator('details', { has: p.locator('summary', { hasText: title }) }); ok(`${w} ${name}: one entry`, await q.count() === 1);
    await q.evaluate((d) => { d.open = true; d.id = 'mk-faq'; d.style.marginTop = '60px'; }); await shot('#mk-faq', t + ', as the FAQ page draws it', name);
  } };
  const F080 = 'who is it waiting on, and where is its Done-when', F120 = 'which ticket gets the next turn', F050 = 'withdraw a task or record a ruling';

  // F. the first release
  if (only === 'first') {
    const Q1 = 'Task #452, the CEO asks: "Approve the playbooks draft as the Done-when asks?', Q2 = 'Task #503, the CEO asks: "Approve the playbooks draft (claude-docs/', NOL = 'A reply to an email moves nothing.', HD = 'This ticket waits for Jason\'s answer. Nothing is approved until he records it here.', HJ = 'This ticket waits for your answer. Nothing is approved until you record it here.';
    const LATER = /closes on|7 days|remind|closing date|Ask the Project Manager|can run or withdraw/i, whole = () => p.locator('.st-t').evaluate((e) => { const c = e.cloneNode(true); c.querySelectorAll('script,style').forEach((x) => x.remove()); return c.textContent; });
    const clean = async (f) => { const x = await whole(); ok(`${w} ${f}: nothing of the second release on the page`, !LATER.test(x), x.match(LATER)); };
    for (const [f, t, ...xs] of [['first-two', 'FIRST RELEASE: two open briefs, as staff see it', HD, Q1, Q2, 'Only Jason can answer, with Record ruling on his own login, on this page: ' + LINK, 'He answers one brief at a time, and only that brief\'s task then runs with his words when this ticket\'s turn comes.', NOL, 'Status is greyed while this ticket waits for Jason: nobody can mark it done.'],
      ['first-two-jason', 'FIRST RELEASE: two open briefs, on Jason\'s own login', HJ, Q1, Q2, 'Answer on this page, with Record ruling. You answer one brief at a time', NOL + ' This page: ' + LINK, 'Status is greyed while this ticket waits for you'],
      ['first-one', 'FIRST RELEASE: one open brief, as staff see it', HD, Q2, 'The brief\'s task then runs with his words', NOL, LINK], ['first-one-jason', 'FIRST RELEASE: one open brief, on Jason\'s own login', HJ, Q2, 'The brief\'s task then runs with your words', NOL, LINK]]) {
      await open(f); const x = await text('#st-wait'); has(`${f}: its words`, x, ...xs); ok(`${w} ${f}: no task title in the box`, !/never sent|Answer the escalation/.test(x)); await clean(f);
      const c = p.locator(w === 390 ? '[data-st=mvopen]' : '#st-status'); ok(`${w} ${f}: Status is greyed, its title says why`, await c.isDisabled() && (await c.getAttribute('title')).startsWith('Status is greyed while')); ok(`${w} ${f}: the link is seen whole`, await p.locator('#st-wait a').evaluate((a) => a.getBoundingClientRect().right <= document.querySelector('#st-wait').getBoundingClientRect().right));
      ok(`${w} ${f}: no list offers this wait`, !(await p.locator('#mv-kind').innerHTML()).includes('Jason')); await box(f, t);
      await p.locator('#st-tasks tr.trow', { hasText: 'Answer the escalation' }).locator('[data-st=tg]').click(); const wd = p.locator('#st-tasks [data-st=twd]:visible'), rn = p.locator('#st-tasks [data-st=trun]'); ok(`${w} ${f}: Run and Withdraw as live has them`, await wd.count() === 1 && await wd.isEnabled() && (await rn.evaluateAll((x) => x.every((b) => !b.disabled && !b.classList.contains('run-m')))));
      if (f === 'first-two') await shot('#st-tasks', 'FIRST RELEASE: the tasks, with Run and Withdraw as live has them', 'first-tasks');
    }
    await open('first-one'); await thread(); has('first: why it went Pending quotes the question', await row(1), 'Status Escalated → Pending', 'task #503: "Approve the playbooks draft (…) as the Done-when asks?"'); has('first: its turn is over', await row(0), TURN, 'Next: TRV-20260105-00002.'); await all(); await shot('#st-thread', 'FIRST RELEASE: the thread, it goes Pending and its turn passes on', 'first-thread');
    await open('first-one'); await openRuling(); has('first, staff form', await text('#st-rl'), 'Only Jason\'s own ruling, on his own login, answers this ticket. If he told you his answer, ask him to record it himself: ' + LINK, 'it isn\'t his approval, and the ticket still needs his own ruling'); await formShot('first-form-staff', 'FIRST RELEASE: Record ruling, as staff see it');
    await open('first-one-jason'); await openRuling(); has('first, his form, one brief', await text('#st-rl'), 'Task #503, the CEO asks:', 'Your answer, in your own words', 'Recorded on your own login, this is your answer.'); await formShot('first-form-one', 'FIRST RELEASE: Record ruling on Jason\'s own login, one brief');
    await p.locator('[data-st=rlwhose]').click(); has('first, someone else\'s words', await text('#st-rl'), 'It isn\'t your answer, and the ticket still needs your own ruling.', 'Who said it'); await formShot('first-form-other', 'FIRST RELEASE: the same form after "Record someone else\'s words"');
    await open('first-two-jason'); await openRuling(); ok(`${w} first, chooser: nothing preselected, two choices`, await p.locator('[name=rl-brief]').count() === 2 && await p.locator('[name=rl-brief]:checked').count() === 0); has('first, chooser: each choice quotes its question', await text('#rl-pick'), 'Which brief are you answering?', Q1, Q2);
    await p.locator('#rl-text').fill('Yes. Name the reply times in Billing too.'); await save(); ok(`${w} first, chooser: none chosen says so beside the choices, and puts the cursor there`, (await text('#rl-pickno')) === 'Choose which brief you are answering.' && await p.evaluate(() => document.activeElement.name === 'rl-brief')); await formShot('first-form-none', 'FIRST RELEASE: two briefs, none chosen');
    let sent = null; await p.exposeFunction('mkF' + w, (x) => { sent = x; }); await p.evaluate((n) => { window.fetch = (u, o) => { if (o && o.body) window[n](o.body); return Promise.resolve({ json: () => Promise.resolve({ csrf_token: 'x', ok: false, error: { message: 'mockup' } }) }); }; }, 'mkF' + w);
    await p.locator('[name=rl-brief][value="503"]').check(); await p.evaluate(() => { document.querySelector('#rl-pickno').hidden = true; document.activeElement.blur(); }); await formShot('first-form-two', 'FIRST RELEASE: two briefs, he answers #503'); await save(); await p.waitForTimeout(150); ok(`${w} first, chooser: what is sent names #503`, sent && sent.includes('task #503') && !sent.includes('#452'), sent);
    const YU = 'Your own ruling can\'t be undone yet. To change your answer, record a new ruling on the same brief before its task starts.', SU = 'Jason\'s own ruling can\'t be undone yet. To change his answer, he records a new ruling on the same brief before its task starts.';
    for (const [f, why, t] of [['first-answered', SU, 'as staff see it'], ['first-answered-jason', YU, 'on Jason\'s own login']]) {
      await open(f); ok(`${w} ${f}: no box outside Pending, and its line is true`, (await text('#st-wait')) === 'Waiting on: task #503, which runs with Jason\'s words when this ticket\'s turn comes', await text('#st-wait')); await box(f + '-top', 'FIRST RELEASE: the top of the page after he answers #503'); await all(); const x = await text('#st-thread'); has(`${f}: the thread`, x, 'on his own login: "Yes. Name the reply times in Billing too."', 'The wait is over for now: Jason answered the CEO\'s brief (task #503) on his own login. Its task runs with his words when this ticket\'s turn comes. The ticket then waits for his answer to task #452.', why); has(`${f}: the line into Pending quotes both questions`, await p.locator('#st-thread').textContent(), 'Task #452 asks: "Approve the playbooks draft as the Done-when asks?". Task #503 asks: "Approve the playbooks draft (…) as the Done-when asks?"'); ok(`${w} ${f}: Status and Priority on one line`, w === 390 || await p.evaluate(() => Math.abs(document.querySelector('#st-status').getBoundingClientRect().top - document.querySelector('#st-pri').getBoundingClientRect().top) < 3));
      const u = p.locator('#st-thread [data-st=undo][disabled]:visible'); ok(`${w} ${f}: Undo on his ruling is greyed, with its reason`, await u.count() === 1 && (await u.getAttribute('title')) === why); await clean(f); await shot('#st-thread', 'FIRST RELEASE: after he answers #503, ' + t, f);
    }
    await open('first-answered-jason'); await openRuling(); has('first, answering again', await text('#rl-pick'), Q1, Q2, 'You have answered this. A new answer replaces it, until the task starts.'); ok(`${w} first, answering again: only #503 is marked answered`, (await text('#rl-pick')).split('You have answered this').length === 2 && !/then waits for your answer/.test(await text('#st-rl'))); await formShot('first-form-again', 'FIRST RELEASE: he changes his answer before the task starts');
    await open('first-again'); await all(); has('first, a new answer', await text('#st-thread'), 'Jason answered the CEO\'s brief (task #503) again on his own login. This answer replaces the one before it, and the task runs with it when this ticket\'s turn comes.'); await shot('#st-thread', 'FIRST RELEASE: the thread after his second answer', 'first-again');
    await open('first-relayed'); await all(); const rl = await text('#st-thread'); has('first, words passed on', rl, 'passed on by Sample staff: "Yes, go ahead with the draft." (why: he said it on a call). Kept on the ticket: it isn\'t Jason\'s approval, and the ticket still waits for his own ruling. If this is Jason\'s answer, ask him to record it himself: ' + LINK, 'recorded by Jason: "The draft fits the queue."', 'Jason recorded it as someone else\'s words: it isn\'t his answer, and the ticket still waits for his own ruling.', 'passed on by the CEO: "The draft is fine by me." (why: he answered the CEO directly). Kept on the ticket: it isn\'t Jason\'s approval on this ticket.'); await shot('#st-thread', 'FIRST RELEASE: words passed on, by staff and by the CEO', 'first-relayed');
    const L7 = LINK.replace('/5#', '/7#'), QV = 'The question: "May a business post photos of its customers without asking each of them?"';
    await open('first-tier5'); const v = await text('#st-wait'); has('first, Tier V, staff', v, HD, QV, 'His ruling closes the question.', L7, NOL); await clean('first-tier5'); await box('first-tier5', 'FIRST RELEASE: a Tier V question with no brief task, as staff see it');
    await open('first-tier5-jason'); const vj = await text('#st-wait'); has('first, Tier V, Jason', vj, HJ, QV, 'Your ruling closes the question.', L7, NOL); await box('first-tier5-jason', 'FIRST RELEASE: a Tier V question with no brief task, on Jason\'s own login'); await openRuling(); const vf = await text('#st-rl'); has('first, Tier V form', vf, 'May a business post photos', 'this is your answer.'); ok(`${w} first, Tier V: no line talks of a brief`, ![v, vj, vf].some((x) => /brief/i.test(x))); await formShot('first-tier5-form', 'FIRST RELEASE: Record ruling on a Tier V question');
    await open('first-tier5-answered'); await all(); has('first, Tier V answered', await text('#st-thread'), 'The wait is over: Jason answered the question on his own login, and it is closed.', 'Your own ruling can\'t be undone yet. To change your answer, record a new ruling on this ticket.'); await shot('#st-thread', 'FIRST RELEASE: the Tier V question after his ruling', 'first-tier5-answered');
    await faqs([['first-faq-0080', F080, 'FIRST RELEASE: FAQ 0080'], ['first-faq-0120', F120, 'FIRST RELEASE: FAQ 0120'], ['first-faq-0050', F050, 'FIRST RELEASE: FAQ 0050']]);
    continue;
  }

  // 1. the ticket waiting for Jason, as staff see it
  await open('waiting');
  if (w === 390) { ok('390 waiting: the status is whole in the header', await shows('.st-mh .chip') && (await text('.st-mh .chip')).replace(/\s+/g, ' ') === ST, await text('.st-mh .chip')); }
  else { const s = await p.locator('#st-status').evaluate((e) => { const c = document.createElement('canvas').getContext('2d'); c.font = getComputedStyle(e).font; return [e.selectedOptions[0].text, c.measureText(e.selectedOptions[0].text).width, e.clientWidth]; }); ok('1280 waiting: the status is whole in its control', s[0] === ST && s[1] + 24 < s[2], s); ok('1280 waiting: Status and Priority on one line', await p.evaluate(() => Math.abs(document.querySelector('#st-status').getBoundingClientRect().top - document.querySelector('#st-pri').getBoundingClientRect().top) < 3)); }
  const wt = await text('#st-wait'); has('waiting: who, what to do, why Status is greyed, the date with its zone', wt, 'Waiting on: Requester reply (Jason), his answer to the CEO\'s brief, ' + BRIEF, 'Only Jason can answer this, with Record ruling on his own login.', 'press Ask the Project Manager', 'Status is greyed until he answers', 'closes on 1/1/27 8:05 AM MST at the earliest');
  ok(`${w} waiting: opens with no control staff can't use`, !/The action is done|run again/.test(wt), wt);
  const c = p.locator(w === 390 ? '[data-st=mvopen]' : '#st-status'); ok(`${w} waiting: Status is greyed, its title says why`, await c.isDisabled() && (await c.getAttribute('title')).startsWith('Status is greyed until he answers'));
  ok(`${w} waiting: no list offers this wait`, !(await p.locator('#mv-kind').innerHTML()).includes('Jason'));
  await shot('.st-t', 'the ticket waiting for Jason, as staff see it', 'waiting');
  await p.locator('[data-st=askpm]').click(); await p.locator('[data-st=askapply]').click(); has('ask: an empty one says what is missing', await text('#st-ask'), 'What do you need?', 'Say what you need.', 'adds a task for the Project Manager. It runs when this ticket\'s turn comes. The ticket then waits for Jason again, unless the brief was withdrawn.');
  await p.keyboard.press('Escape'); await p.locator('#ask-text').press('Escape').catch(() => {}); if (await p.locator('#st-ask').isVisible()) await p.locator('[data-st=askcancel]').click(); ok(`${w} ask: it closes`, !(await p.locator('#st-ask').isVisible()));
  await open('waiting'); await p.locator('[data-st=askpm]').click(); await p.locator('#ask-text').fill('The draft changed since the brief: Billing has new reply times. Can the brief be updated?'); await p.evaluate(() => document.activeElement.blur());
  await box('ask-form', 'Ask the Project Manager, its form open');
  await open('asked'); await thread(); has('asked: the system says what happens next', (await row(0)), 'Status Pending → Evaluating: The wait is over for now: Sample staff asked the Project Manager (task #453). That task runs when this ticket\'s turn comes. The ticket then waits for Jason again, unless the brief was withdrawn.'); has('asked: the lines name who and what', (await row(1)) + (await row(2)), 'Applied (page, Sample staff): asked the Project Manager, task #453', 'Task added: Sample staff asks: The draft changed'); ok(`${w} asked: the task is the Project Manager's`, (await p.locator('#st-tasks').textContent()).includes('Project Manager · Queued'));
  await all(); await shot('#st-thread', 'the thread after staff asked the Project Manager', 'asked-thread');
  await open('waiting'); await thread(); has('waiting: its turn is over, and which is next', await row(0), TURN, 'Next: TRV-20260105-00002.'); has('waiting: why it went Pending', await row(1), 'nothing is approved without Jason\'s own answer');
  await all(); await shot('#st-thread', 'the thread: it goes Pending and why, its turn is over, which ticket is next', 'waiting-thread');

  // 2. Run and Withdraw on the brief, and Add a task
  await open('waiting'); await fold(); const vis = (a) => p.locator(`#st-tasks [data-st=${a}]:visible`);
  ok(`${w} greyed: one Run and one Withdraw, both greyed with their reason`, await vis('trun').count() === 1 && await vis('trun').isDisabled() && await vis('twd').count() === 1 && await vis('twd').isDisabled() && (await vis('twd').getAttribute('title')).startsWith('Only the CEO, the Project Manager and Jason'));
  has('greyed: the reason is in words too', await text('#st-tasks'), 'Only the CEO, the Project Manager and Jason (the Founder) can run or withdraw the CEO\'s brief to Jason. If it must change or isn\'t needed, press Ask the Project Manager, above.');
  await p.locator('[data-st=tmore]').click(); await p.locator('[data-st=tadd]').click(); has('add a task: it says what happens next', await text('#st-tf'), 'The ticket works this task when this ticket\'s turn comes, then waits for Jason again.'); await p.evaluate(() => document.activeElement.blur());
  await shot('#st-tasks', 'Run and Withdraw on the brief, and Add a task, as staff see them', 'greyed', w === 1280 ? ['.st-top', '#st-tasks'] : ['#st-tasks']);

  // 3. Jason's box and form
  await open('waiting-jason'); const jt = await text('#st-wait'); has('Jason: the question, where he answers, the date', jt, ASKS, 'Answer here, with Record ruling. A reply to an email moves nothing.', 'runs with your words when this ticket\'s turn comes', 'Status is greyed until you answer', 'closes on 1/1/27 8:05 AM MST at the earliest');
  await fold(); ok(`${w} Jason: Run and Withdraw are his to press`, await vis('trun').isEnabled() && await vis('twd').isEnabled()); await fold();
  await box('waiting-jason', 'what Jason sees on his own login');
  await openRuling(); const own = ['#rl-by', '#rl-at', '#rl-cite', '#rl-why'];
  has('ruling: the question is in the form, which opens as his answer', await text('#st-rl'), ASKS, 'Your answer, in your own words', 'this is your answer', 'Record my answer', 'Record someone else\'s words');
  ok(`${w} ruling: when, where, who and why are not asked`, (await Promise.all(own.map((x) => p.locator(x).isVisible()))).every((v) => !v)); ok(`${w} ruling: the question is seen once at 390`, w === 1280 || !(await p.locator('#st-wait .q').isVisible()));
  await p.locator('#rl-text').fill('Yes, I approve the draft. Name the reply times in Billing too.'); await p.evaluate(() => document.activeElement.blur()); await formShot('ruling', 'Record ruling on Jason\'s own login');
  let sent = null; await p.exposeFunction('mkSent' + w, (x) => { sent = x; }).catch(() => {}); await p.evaluate((n) => { window.fetch = (u, o) => { if (o && o.body) window[n](o.body); return Promise.resolve({ json: () => Promise.resolve({ csrf_token: 'x', ok: false, error: { message: 'mockup' } }) }); }; }, 'mkSent' + w);
  await save(); await p.waitForTimeout(150); ok(`${w} ruling: one press sends his words with the time and why filled in`, sent && /"type":"ruling"/.test(sent) && /"said_at":"20/.test(sent) && sent.includes("It answers the CEO's brief, task #452"), sent);
  await p.locator('[data-st=rlwhose]').click(); has('someone else\'s words: says it isn\'t his answer', await text('#st-rl'), 'It isn\'t your answer, and the ticket still waits for you.', 'Who said it', 'Record their words', 'This is my own answer'); ok(`${w} someone else's words: nothing filled in for them`, (await Promise.all(own.map((x) => p.locator(x).inputValue()))).every((v) => v === '') && await p.locator('#rl-by').isVisible());
  await p.locator('#rl-text').fill(''); await p.evaluate(() => { document.activeElement.blur(); document.querySelector('[data-st-rl]').hidden = true; }); await shot('#st-rl', 'the same form after "Record someone else\'s words"', 'ruling-other');
  await p.locator('[data-st=rlwhose]').click(); ok(`${w} someone else's words: the way back`, !(await p.locator('#rl-by').isVisible()) && low(await text('#st-rl')).includes('record my answer'));

  // two briefs: he chooses
  await open('two-jason'); has('two briefs: both questions in the box', await text('#st-wait'), 'his answers to the CEO\'s 2 briefs (tasks #452 and #460)', 'Task #452, the CEO asks:', 'Task #460, the CEO asks:', 'You answer one brief at a time.'); await box('two', 'two briefs, as Jason sees them');
  await openRuling(); ok(`${w} two briefs: nothing is chosen for him, and no "both"`, await p.locator('[name=rl-brief]').count() === 2 && await p.locator('[name=rl-brief]:checked').count() === 0 && !/\bboth\b/i.test(await text('#st-rl')));
  await p.locator('#rl-text').fill('Yes, within one working day.'); await save(); ok(`${w} two briefs: no choice is refused in words`, (await text('[data-st-rl]')) === 'Choose which brief you are answering.');
  await p.evaluate(() => document.activeElement.blur()); await formShot('two-form', 'two briefs: Record ruling pressed before one is chosen'); has('two briefs: what one answer does', await text('#rl-note'), 'Only that brief\'s task runs with your words', 'then waits for your answer to the other');
  await open('two'); has('two briefs, staff', await text('#st-wait'), 'If a brief must change or isn\'t needed, press Ask the Project Manager.');

  // staff pass his words on
  await open('waiting'); await openRuling(); has('staff form: ask him, with the full link; not his approval', await text('#rl-note'), 'ask him to record it himself: ' + LINK, 'it isn\'t his approval, and the ticket still waits for him'); ok(`${w} staff form: the link works`, await p.locator('#rl-note a').getAttribute('href') === LINK);
  await p.locator('#rl-at').fill('2026-12-26T10:30'); await p.evaluate(() => document.activeElement.blur()); await shot('#st-rl', 'Record ruling as staff, passing his words on', 'ruling-staff');
  await open('relayed'); await thread(); const rl = await row(0); has('relayed: who, not his approval, the way on', rl, 'passed on by Sample staff', 'Kept on the ticket: it isn\'t Jason\'s approval, and the ticket still waits for his own ruling. Ask him to record it himself: ' + LINK); has('relayed: it moved nothing', await text('#st-wait'), 'Requester reply (Jason)', '1/1/27 8:05 AM MST');
  ok(`${w} relayed: the time is the site's own element`, await p.locator('#st-thread tr.hrow').first().locator('td').nth(1).locator('time[data-tv-time]').count() === 1);
  await all(); ok(`${w} relayed: the link is whole, not cut at the edge`, await p.locator('#st-thread a').first().evaluate((a) => [...a.getClientRects()].every((r) => r.right <= innerWidth - 4))); await shot('#st-thread', 'the thread after a ruling passed on by staff: it moves nothing', 'relayed-thread');

  // his own ruling, and its Undo
  await open('answered'); await thread(); has('answered: his login, his words, when it runs', (await row(0)) + (await row(1)), 'Status Pending → Evaluating: The wait is over: Jason answered', 'runs with his words when this ticket\'s turn comes.', 'on his own login: "Yes, I approve the draft.'); ok(`${w} answered: nothing waits on him now`, await p.locator('#st-wait').count() === 0 && !(await text('.st-t')).includes(ST));
  const un = p.locator('#st-thread tr.hrow').nth(1).locator('[data-st=undo]'); ok(`${w} answered: staff can't undo his ruling, and see why`, await un.isDisabled() && (await row(1)).includes('Only Jason can undo his own ruling.'));
  await all(); await shot('#st-thread', 'the thread after Jason\'s own ruling, as staff see it', 'answered-thread');
  await fold(); has('answered: the task is queued, and whose turn it is', await text('#st-tasks'), 'CEO · Queued: the support queue is paused', "It is TRV-20260105-00002's turn"); await shot('#st-tasks', 'the brief\'s task after his ruling, opened', 'answered-task');
  await open('answered-jason'); await all(); await p.locator('#st-thread tr.hrow').nth(1).locator('[data-st=undo]').click(); has('undo: Jason sees what it does first', await text('.tv-ask'), 'Your words no longer go to any run that hasn\'t started, and the ticket stays where it is.');
  await p.waitForTimeout(250); await p.screenshot({ path: `${out}/undo-panel-${w}.png` });

  // 4. closed, then answered, then reopened
  for (const [f, t, xs] of [['closed', 'closed after 7 days with no ruling, as staff see it', ['Closed after 7 days: Jason recorded no ruling on his own login. Nothing was approved.', LINK, 'Then press Reopen', 'waits for him again']], ['closed-jason', 'closed after 7 days with no ruling, as Jason sees it', ['Closed after 7 days: you recorded no ruling on your own login. Nothing was approved.', ASKS, 'Press Record ruling first, then Reopen', 'waits for you again']]]) {
    await open(f); has(`${f}: true words, and the order`, await text('#st-wait'), ...xs); await fold();
    ok(`${w} ${f}: Reopen works; Run and Withdraw are greyed for everyone, and say why`, await p.locator('#st-wait [data-st=reopen]').isEnabled() && await vis('trun').isDisabled() && await vis('twd').isDisabled() && (await vis('trun').getAttribute('title')) === 'It is closed: reopen it first' && (await text('#st-tasks')).includes('Run and Withdraw task are greyed: the ticket is closed. Reopen it first.') && !/Waiting on/.test(await text('.st-t')));
    await shot('.st-t', t, f, w === 1280 ? ['.st-top', '#st-wait', '#st-tasks'] : ['.st-mh', '#st-wait']); if (f === 'closed' && w === 390) await shot('#st-tasks', 'Run and Withdraw greyed on a Closed ticket', 'closed-task');
    await openRuling(); const n = await text('#rl-note'); ok(`${w} ${f}: the form never says the ticket still waits`, !n.includes('still waits') && /[Pp]ress Reopen/.test(n), n);
  }
  for (const [f, t, x] of [['closed-answered', 'closed, then Jason recorded his ruling, as staff see it', 'Jason has recorded his ruling since, on his own login: 1/2/27 10:05 AM MST.'], ['closed-answered-jason', 'closed, then he recorded his ruling, as Jason sees it', 'You have recorded your ruling since, on your own login: 1/2/27 10:05 AM MST.']]) {
    await open(f); has(`${f}: his answer is there, Reopen is next`, await text('#st-wait'), x, 'Press Reopen to put'); ok(`${w} ${f}: Reopen is the one filled button in the box`, await p.locator('#st-wait .fill').count() === 1 && low(await text('#st-wait .fill')) === 'reopen'); await box(f, t);
  }
  await p.locator('#st-wait [data-st=reopen]').click(); ok(`${w} closed: Reopen asks why in the site's own panel`, await p.locator('.tv-ask', { hasText: 'Why reopen it?' }).isVisible());
  await open('closed-answered'); await thread(); has('closed: the thread\'s note, and his later ruling', (await row(0)) + (await row(1)), 'The ticket is closed: Reopen puts his words to use.', 'Closed: no reply: Jason recorded no ruling on his own login in 7 days for the CEO\'s brief (task #452). Nothing was approved.'); await all(); await shot('#st-thread', 'the thread: the reminder at 2 days, the close at 7, his ruling after it', 'closed-thread');
  await open('reopened'); await thread(); has('reopened: the reason the person wrote', await row(1), 'Status Closed → Diagnosing: Reopened: Jason has answered, so the draft can go on.'); has('reopened: his words are used', await row(0), 'Jason\'s ruling goes to the CEO\'s brief (task #452). Its task runs with his words'); await all(); await shot('#st-thread', 'the thread after Reopen: the reason the person wrote, and what his ruling does', 'reopened-thread');

  // 5. a Tier V question, no brief task
  const QT = 'his ruling on the question: "may a business post photos of its customers without asking each of them?"';
  await open('tier5'); const t5 = await text('#st-wait'); has('Tier V, staff', t5, QT, 'Only Jason can answer this', 'If you need anything else on this ticket, press Ask the Project Manager.'); await shot('.st-t', 'a Tier V question, no brief task, as staff see it', 'tier5');
  await open('tier5-jason'); const t5j = await text('#st-wait'); has('Tier V, Jason', t5j, QT, 'Your ruling closes the question.'); await openRuling(); const t5f = await text('#st-rl'); has('Tier V, his form', t5f, 'The question, as the Project Manager escalated it: "May a business', 'It closes the question.'); ok(`${w} Tier V: no line talks of a brief`, ![t5, t5j, t5f].some((x) => /brief/i.test(x)), [t5, t5j, t5f]); await formShot('tier5-form', 'Record ruling on a Tier V question, on Jason\'s own login');
  await open('tier5-jason'); await box('tier5-jason', 'a Tier V question, as Jason sees it');
  await open('tier5-closed'); const t5c = await text('#st-wait'); has('Tier V, closed', t5c, 'It waited for his ruling on the question', 'the CEO gets his words'); ok(`${w} Tier V, closed: no brief`, !/brief/i.test(t5c), t5c); await box('tier5-closed', 'the Tier V question, closed after 7 days, as staff see it');
  await open('tier5-reopened'); await thread(); has('Tier V, reopened: the reason, and the CEO asks him again', (await row(0)) + (await row(1)) + (await row(2)), 'Reopened: Two businesses asked about this again.', 'The CEO asks him again with task #461'); await all(); await shot('#st-thread', 'the Tier V question reopened with no ruling: the CEO\'s task and the thread', 'tier5-reopened', ['#st-tasks', '#st-thread']);

  // 5b. the reminder, in the site's own plain-text email layout
  for (const [f, id, q, t] of [['email', 5, ASKS, 'the one reminder, 2 days after the brief'], ['email-tier5', 7, 'escalated it: "May a business', 'the reminder for a Tier V question']]) {
    await open(f); const m = await text('#mail .t'); ok(`${w} ${f}: opens as set, quotes the question, says a reply moves nothing, gives the date with its zone and one full link`, m.split('\n\n')[1].startsWith('Decision (nothing changes on the site yet)') && m.includes(q) && m.includes('A reply to this email moves nothing.') && /closes on \w+ \d+, \d{4}, \d+:\d\d [AP]M MST at the earliest/.test(m) && m.split(`https://traversence.com/admin/dashboard/support/${id}#st-wait`).length === 2, m);
    await shot('#mail', t, f);
  }

  // 6. the FAQ
  await faqs([['faq-0080', F080, 'FAQ 0080'], ['faq-0120', F120, 'FAQ 0120'], ['faq-0050', F050, 'FAQ 0050'], ['faq-0020', 'What can I do on a support ticket', 'FAQ 0020'], ['faq-3050', 'answer a Decision Brief in a session', 'FAQ 3050']]);
}
await b.close(); console.log(fails ? fails + ' FAILED' : 'all passed'); process.exit(fails ? 1 : 0);
