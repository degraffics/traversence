// Support queue step 5, r4a: the ticket page's actions in Chromium at 1280 and 390 (r4a.php writes the HTML).
//   node r4a.mjs <out dir> <site root>/website [shots dir]
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], site = process.argv[3], shots = process.argv[4] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const b = await chromium.launch();
const stub = `window.__posts=[];window.fetch=function(u,o){var s=String(u);if(s.indexOf('/api/auth/session.php')>-1)return Promise.resolve({json:function(){return Promise.resolve({csrf_token:'t'})}});
 if(s.indexOf('/api/support.php')>-1){var b=JSON.parse(o.body);window.__posts.push(b);if(b.reason==='REFUSE'||b.evidence==='REFUSE')return Promise.resolve({json:function(){return Promise.resolve({ok:false,error:{message:'Refused: a ticket in Pending cannot take that'}})}});return Promise.resolve({json:function(){return Promise.resolve({ok:true,data:{message:'Done: '+b.act}})}});}
 return Promise.reject(new Error('no'));};window.__reload=0;var _st=window.setTimeout;window.setTimeout=function(f,t){if(t===900){window.__reload++;return 0;}return _st.apply(window,arguments);};`;
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix', locale: 'en-US' });
  const open = async (f) => { const p = await ctx.newPage(); let dlg = 0; p.on('dialog', async (d) => { dlg++; await d.dismiss(); }); await p.addInitScript(stub); await p.goto('file://' + dir + '/' + f + '.html'); await p.addScriptTag({ path: site + '/js/tv-ask.js' }); await p.addScriptTag({ path: site + '/js/tv-time.js' }); await p.waitForTimeout(250); p.__dlg = () => dlg; return p; };
  const posts = (p) => p.evaluate(() => window.__posts);
  const sw = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const vis = (p, sel) => p.locator(sel + ':visible').first();   // the desktop or the phone copy of a button
  const shot = async (p, name) => { if (shots) { await p.waitForTimeout(350); await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: true }); } };

  // --- a Resolving ticket with an open task
  let p = await open('r4a-open');
  ok(`${w}: no sideways scroll`, await sw(p));
  ok(`${w}: no stray empty notice is drawn on load (the placeholders are not data-tv-status)`, (await p.locator('.tv-note').count()) === 0);
  const mdTitle = await p.locator('[data-st=mdone]').first().getAttribute('title');
  ok(`${w}: Mark Done is disabled with the title "1 task not done"`, (await p.locator('[data-st=mdone]').first().isDisabled()) && mdTitle === '1 task not done', mdTitle);
  const diagBtn = w === 1280 ? p.locator('.st-top [data-st=diag]') : p.locator('.st-mtop [data-st=diag]');
  ok(`${w}: Diagnostic is enabled`, await diagBtn.isEnabled());
  await diagBtn.click(); await p.waitForTimeout(120);
  ok(`${w}: Diagnostic posts act=diagnose`, JSON.stringify((await posts(p)).map((x) => x.act)) === '["diagnose"]');
  // Escalate: a TvAsk panel asks the reason
  if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.waitForTimeout(100); ok('390: the ⋯ menu holds Escalate and Respond (Respond greyed here: the ticket has no account to write to, r4b), each 44px tall, inside the viewport', (await p.locator('#st-sbar .menu button').count()) === 2 && (await p.locator('#st-sbar .menu button').evaluateAll((a) => a.every((x) => x.getBoundingClientRect().height >= 44 && x.getBoundingClientRect().top >= 0))) && await p.locator('#st-sbar .menu button[data-st=esc]').isEnabled() && await p.locator('#st-sbar .menu button[data-st=respond]').isDisabled()); await shot(p, 'r4a-menu'); await p.locator('#st-sbar .menu button[data-st=esc]').click(); }
  else await p.locator('.st-top [data-st=esc]').click();
  await p.waitForTimeout(200);
  ok(`${w}: Escalate asks for the reason in a TvAsk panel (never a browser dialog); nothing is posted yet`, await p.locator('.tv-ask').isVisible() && (await posts(p)).length === 1 && p.__dlg() === 0);
  await shot(p, 'r4a-escalate');
  await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(100);
  ok(`${w}: an empty reason keeps the panel open and posts nothing`, await p.locator('.tv-ask').isVisible() && (await posts(p)).length === 1);
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  ok(`${w}: Esc closes it and posts nothing`, (await p.locator('.tv-ask').count()) === 0 && (await posts(p)).length === 1);
  if (w === 390) { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar .menu button[data-st=esc]').click(); } else await p.locator('.st-top [data-st=esc]').click();
  await p.waitForTimeout(200); await p.locator('.tv-ask-in').fill('needs the tier IV executive'); await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(150);
  const last = (await posts(p)).at(-1); ok(`${w}: with a reason it posts act=escalate and the reason`, last.act === 'escalate' && last.reason === 'needs the tier IV executive', last);
  const rl0 = await p.evaluate(() => window.__reload);
  if (w === 1280) await p.locator('.st-top [data-st=esc]').click(); else { await p.locator('#st-sbar details.more > summary').click(); await p.locator('#st-sbar .menu button[data-st=esc]').click(); }
  await p.waitForTimeout(200); await p.locator('.tv-ask-in').fill('REFUSE'); await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(200);
  ok(`${w}: when the engine refuses, its own words are shown in a notice (the Status panel's failure path no longer needs a placeholder that tv-ask.js has already replaced)`, await p.locator('.tv-note:visible', { hasText: 'cannot take that' }).count() >= 1 , await p.locator('.tv-note:visible').count());
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);   // the phone's notice is a popup
  // add a task, in place
  await p.locator('[data-st=tadd]').click(); await p.waitForTimeout(100);
  ok(`${w}: "+" opens the add-task form in place (the panel stays open); an empty task posts nothing and says so`, await p.locator('#st-tf').isVisible() && await p.locator('#st-tasks[open]').count() === 1);
  await p.locator('[data-st=tfapply]').click(); const nPosts = (await posts(p)).length;
  ok(`${w}: empty task: a notice says so, no post`, await p.locator('.tv-note:visible', { hasText: 'Say what the task is' }).count() >= 1 && nPosts === 3, nPosts);
  await p.locator('#tf-task').fill('Read the page as a customer'); await p.locator('[data-st=tfapply]').click(); await p.waitForTimeout(120);
  ok(`${w}: the task posts act=task_add with its words`, (await posts(p)).at(-1).act === 'task_add' && (await posts(p)).at(-1).task === 'Read the page as a customer');
  // task done: tick it, a panel asks for the evidence
  const open1 = p.locator('input[data-tid]').first();
  await open1.check({ force: true }); await p.waitForTimeout(200);
  ok(`${w}: ticking a task asks for its evidence in a TvAsk panel`, await p.locator('.tv-ask').isVisible() && p.__dlg() === 0);
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  ok(`${w}: cancelling unticks it and posts nothing`, !(await open1.isChecked()) && (await posts(p)).at(-1).act === 'task_add');
  await open1.check({ force: true }); await p.waitForTimeout(150); await p.locator('.tv-ask-in').fill('read /admin/x: shows the hours'); await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(150);
  const td = (await posts(p)).at(-1); ok(`${w}: with evidence it posts act=task_done, the task id and the proof`, td.act === 'task_done' && /^\d+$/.test(String(td.task_id)) && td.evidence === 'read /admin/x: shows the hours', td);
  ok(`${w}: the done task's checkbox is read only`, (await p.locator('#st-tasks input[type=checkbox][checked][disabled]').count()) >= 1);
  ok(`${w}: no browser dialog was shown`, p.__dlg() === 0);
  ok(`${w}: no sideways scroll after all that`, await sw(p));
  // thread: the Diagnostic lines are there (open ticket: run 1)
  await p.close();

  // --- all tasks done: Mark Done is live
  p = await open('r4a-all');
  const md = vis(p, '[data-st=mdone]'); ok(`${w}: with every task done Mark Done is enabled`, await md.isEnabled() && (await p.locator('[data-st=mdone]').first().getAttribute('title')) === null);
  await md.click(); await p.waitForTimeout(200);
  ok(`${w}: Mark Done asks to confirm in a TvAsk gate (no browser dialog), posting nothing yet`, await p.locator('.tv-ask').isVisible() && (await posts(p)).length === 0 && p.__dlg() === 0);
  await shot(p, 'r4a-markdone');
  await p.locator('.tv-ask .yes').click(); await p.waitForTimeout(200);
  ok(`${w}: confirming posts act=mark_done`, JSON.stringify((await posts(p)).map((x) => x.act)) === '["mark_done"]', await posts(p));
  await p.close();

  // --- a Closed ticket: nothing to do, each button says why
  p = await open('r4a-closed');
  const dis = await p.locator('[data-st=diag],[data-st=esc],[data-st=mdone],[data-st=tadd]').evaluateAll((a) => a.map((x) => [x.disabled, x.title]));
  ok(`${w}: on a Closed ticket Diagnostic, Escalate, Mark Done and "+" are greyed, each with its reason`, dis.length >= 4 && dis.every(([d, t]) => d && t.length > 5), dis);
  await p.close();

  // --- the thread: one entry has nothing hidden, so no "Show all"
  p = await open('r4a-one');
  ok(`${w}: with a single thread entry there is no "Show all" link`, !(await p.locator('[data-st=all]').isVisible()));
  if (w === 390) { await p.locator('#st-thread > summary').click(); await p.waitForTimeout(250); ok('390: opened, its one entry shows and still no "Show all"', await p.locator('#st-thread tr.hrow:visible').count() === 1 && !(await p.locator('[data-st=all]').isVisible())); }
  await p.close();

  // --- the status move panel closes with Esc and with an outside click (R24)
  p = await open('r4a-open');
  const sel = w === 1280 ? '#st-status' : '#st-status-m';
  if (w === 390) { await p.locator('[data-st=mvopen]').click(); await p.waitForTimeout(100); }
  const opts = await p.locator(sel + ' option').evaluateAll((a) => a.map((o) => o.value).filter(Boolean));
  await p.locator(sel).selectOption(opts[0]); await p.waitForTimeout(100);
  ok(`${w}: choosing a status opens the move panel`, await p.locator('#st-mvp.on').count() === 1);
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  ok(`${w}: Esc closes the move panel and puts the control back`, await p.locator('#st-mvp.on').count() === 0 && (await p.locator('#st-status').inputValue()) === '');
  if (w === 390) { await p.locator('[data-st=mvopen]').click(); await p.waitForTimeout(100); }
  await p.locator(sel).selectOption(opts[0]); await p.waitForTimeout(100);
  await p.locator('#st-req > summary .st-sj .t').click({ position: { x: 3, y: 3 }, force: true }); await p.waitForTimeout(150);
  ok(`${w}: a click outside the panel closes it`, await p.locator('#st-mvp.on').count() === 0);
  if (w === 390) { await p.locator('[data-st=mvopen]').click(); await p.waitForTimeout(100); }
  await p.locator(sel).selectOption(opts[0]); await p.waitForTimeout(100); await p.locator('#mv-reason').click();
  ok(`${w}: a click inside the panel does not close it`, await p.locator('#st-mvp.on').count() === 1);
  await shot(p, 'r4a-page');
  await p.close(); await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
