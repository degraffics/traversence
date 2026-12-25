// Opens every state of support-queue-2487.html at 1280 and 390 and reports what a reader would trip on.
// Run: node design/mockups/2487/check.mjs     Exit 1 when anything fails. Reuses tools/page-audit/design-rules.mjs.
//   --shots     draw shots/ again from the page, then check
//   --self      the check itself: it breaks a copy of the page one way at a time, and each fault must be reported
// A full pass writes result.json (each file's SHA-256), which the ticket's finish check needs; any other full run removes it.
//   --only a,b  these states only (never a full pass)
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import fs from 'node:fs';
import os from 'node:os';
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { readInPage, CONTRAST } from '../../../tools/page-audit/design-rules.mjs';
let chromium;
try { ({ chromium } = createRequire(import.meta.url)('playwright')); } catch { ({ chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright')); }
const here = path.dirname(fileURLToPath(import.meta.url));
const has = f => process.argv.includes(f), only = has('--only') ? process.argv[process.argv.indexOf('--only') + 1].split(',') : null;
const PAGE = path.join(here, 'support-queue-2487.html'), SHOTS = path.join(here, 'shots');
const KINDS = ['states', 'shots', 'sideways scroll', 'text under 12px', 'contrast', 'targets under 30px', 'emoji', 'text cut mid-word', 'text on text', 'bar covering content',
  'first screen', 'keyboard', 'Esc', 'greyed without a reason', 'dead buttons', 'paths', 'statuses', 'not drawn', 'outside requests', 'script errors'];
const ROWS = { 1280: 8, 390: 4 };            // whole rows of the staff list on the first screen, with the status headings (v4)
const CHOICES = ['t5-decide', 't5-yes'];     // at 390 both choices show at once, clear of the bar
// What a person does, and what must be true after it: [state, the buttons pressed in turn (a { type } fills the box, or the one labelled { into }), { at: the state it ends in, says, gone, view and count: the list's, down: how far the chosen count falls }]
const PATHS = [
  ['t5-yes', [/^Approve the playbooks$/], { at: 't5-approved', says: /You approved the playbooks/ }],
  ['t5-change', [{ type: 'Example words' }, /^Send my changes$/], { at: 't5-changes-sent', says: /Nothing is approved/ }],
  ['t5-approve-fail', [/^Try again$/], { at: 't5-approved', says: /You approved the playbooks/ }],
  ['t5-fail', [/^Try again$/], { at: 't5-changes-sent', says: /Nothing is approved/ }],
  ['t5-fail-unknown', [/^Look now$/, /send again$/], { at: 't5-changes-sent', says: /Nothing is approved/ }],
  ['t5-draft', [/^Throw it away$/], { says: /Draft thrown away/, gone: /Your draft is back/ }],
  ['t6-running', [/^Run checks$/], { at: 'action-done', says: /Checks run/ }],
  ['action-failed', [/^Try again$/], { at: 'action-done', says: /Checks run/ }],
  ['action-unknown', [/^Look now$/, /run checks again$/], { at: 'action-done', says: /Checks run/ }],
  ['t6-changed', [/^Save$/], { says: /Saved/, gone: /Not saved yet|isn't saved/ }],
  ['t6-save-conflict', [/^Use mine$/], { says: /Saved/, gone: /isn't saved|Not saved yet/ }],
  ['t6-save-conflict', [/^Keep theirs$/], { gone: /isn't saved|Not saved yet|You chose/ }],
  ['t4-late', [/^Restart it$/], { says: /Restarted/, gone: /You restart it|Late step/ }],
  ['list-escalated', [/^Restart it$/], { says: /Restarted/, down: 1 }],
  ['t7-answer-chosen', [/^Send my answer$/], { at: 't7-answered', says: /Answered|You answered/ }],
  ['x-reply-filled', [/^Send to Example member$/], { at: 'x-reply-sent', says: /Sent to Example member/ }],
  ['x-reply-failed', [/^Try again$/], { at: 'x-reply-sent', says: /Sent to Example member/ }],
  ['new-filled', [/^Create ticket$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-member', [/^Create ticket$/], { at: 'new-made-member', says: /You can see what you sent\. The rest of this ticket is private to the people working on it\./, gone: /Understand what is asked/ }],
  ['new-fail', [/^Try again$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-unknown', [/^Look now$/, /create it again$/i], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['list-escalated', [/^Create ticket$/, /^Cancel$/], { view: /Escalated/, gone: /What is it about/, down: 0 }],
  ['new-fail-ours', [/^Try again$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-unknown', [/^Look now$/, /^Look again$/, /^Open it$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-unknown', [/^Cancel$/, /^Create ticket$/], { says: /We can't tell if your ticket was created/, gone: /Your draft is back/ }],
  ['new-signedout', [/^Sign in again$/, /^Create ticket$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-file-fail', [/^Create ticket$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-empty', [{ type: 'Example words', into: /What is it about/ }, { type: 'Example words', into: /What do you need/ }, /^Create ticket$/], { at: 'new-made', says: /TRV-20261225-\d{5}/ }],
  ['new-made', [/^Back to the list$/], { at: 'new-made-list', says: /TRV-20261225-\d{5}/, count: 130 }],
  ['new-made', [/^Back to the list$/, /^Create ticket$/], { says: /What is it about/, count: 130 }],
  ['new-draft', [/^Throw it away$/], { says: /Draft thrown away/, gone: /Your draft is back/ }],
  ['x-record-filled', [/^Keep this note$/], { at: 'x-record-kept', says: /Note kept/ }],
];
let fails = {}, outside = new Set(), note = { header: 0, folds: 0, links: 0, undrawn: new Set() };
const add = (k, where, what) => { (fails[k] ??= []).push(`${where}: ${what}`); };

/* runs in the page */
function look(phone) {
  const r = { small: [], targets: [], cut: [], over: [], header: 0, bar: '' }, lines = [];
  const seen = e => { if (!e.checkVisibility()) return false; const b = e.getBoundingClientRect(), c = getComputedStyle(e); return b.width > 0 && b.height > 0 && c.visibility !== 'hidden' && !e.closest('.vh,.skip'); };
  const name = e => (e.textContent.trim() || e.getAttribute('aria-label') || e.tagName).slice(0, 50);
  const w = document.createTreeWalker(document.getElementById('app'), NodeFilter.SHOW_TEXT);
  for (let n; (n = w.nextNode());) {
    if (!n.data.trim()) continue;
    const e = n.parentElement; if (!seen(e) || e.closest('svg,script')) continue;
    if (parseFloat(getComputedStyle(e).fontSize) < 12) r.small.push(name(e));
    if (e.closest('#content') && !e.closest('.bar,.vh')) { const g = document.createRange(); g.selectNodeContents(n); for (const q of g.getClientRects()) if (q.width > 1) lines.push([q, e, n]); }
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
  lines.sort((a, b) => a[0].top - b[0].top); // two pieces of text drawn over each other
  for (let a = 0; a < lines.length; a++) for (let b = a + 1; b < lines.length && lines[b][0].top < lines[a][0].bottom - 3; b++) {
    const [p, pe, pn] = lines[a], [q, qe, qn] = lines[b];
    if (pn !== qn && Math.min(p.right, q.right) - Math.max(p.left, q.left) > 3 && Math.min(p.bottom, q.bottom) - Math.max(p.top, q.top) > 4) r.over.push(`${name(pe)} / ${name(qe)}`);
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

/* runs in the page: presses every live control in the content, the bar and its panel, each on a fresh drawing of the state */
function pressAll() {
  const out = { dead: [], silent: [], links: 0, undrawn: [], bad: [] }, home = location.hash;
  const find = () => [...document.querySelectorAll('#content button,#content a[href],#content summary,.bar button,.bar a[href],#sheet button,#sheet a[href]')];
  const text = e => (e.textContent.trim() || e.getAttribute('aria-label') || e.tagName).slice(0, 60);
  const sig = () => [location.hash, scrollY, app.innerHTML, [...app.querySelectorAll('[hidden]')].length].join('|');
  const count = find().length;
  for (let k = 0; k < count; k++) {
    history.replaceState(null, '', home); show(); scrollTo(0, 0);
    const e = find()[k]; if (!e) continue;
    for (let a = e.parentElement; a && a !== app; a = a.parentElement) { if (a.matches('details') && !e.matches('summary')) a.open = true; a.hidden = false; if (a.id === 'sheet') a.classList.add('on'); } // open what holds it, as a person would
    if (!e.getClientRects().length) continue; // the other width's copy
    if (e.matches('a') && !e.dataset.go && (!e.getAttribute('href').startsWith('#') || e.getAttribute('href') === '#' || 'nog' in e.dataset)) { if (e.classList.contains('b')) out.bad.push(`"${text(e)}" looks like a button and goes nowhere`); out.links++; continue; } // never followed: they leave the mockup
    if (e.matches('[aria-current],[aria-pressed=true]')) continue;
    for (const v of [e.dataset.go, e.dataset.then]) if (v && !S[v]) out.bad.push(`"${text(e)}" leads to ${v}, which isn't a state`);
    const off = e.getAttribute('aria-disabled') === 'true' || e.disabled, before = sig(); e.click();
    if (off) { const w = document.querySelector('.why.tmp'); const by = (e.getAttribute('aria-describedby') || '').split(' ').map(x => document.getElementById(x)).find(x => x && x.getClientRects().length && x.textContent.trim().length > 11); // its reason already shows beside it
      if (!by && (!w || !w.getClientRects().length || w.textContent.trim().length < 12)) out.silent.push(text(e)); continue; }
    if ('undrawn' in e.dataset) out.undrawn.push(text(e));
    if (sig() === before) out.dead.push(text(e));
  }
  history.replaceState(null, '', home); show(); return out;
}
const shotName = (s, w) => `${/^list-/.test(s) ? '' : 'ticket-'}${s}-${w}.png`;

async function one(browser, url, [s, w], shots) {
  const at = `${s} ${w}`, phone = w === 390;
  const ctx = await browser.newContext({ viewport: { width: w, height: phone ? 844 : 900 }, deviceScaleFactor: 2, timezoneId: 'UTC', reducedMotion: 'reduce' });
  const p = await ctx.newPage();
  p.on('request', q => { if (!/^(file|data|blob):/.test(q.url())) { outside.add(q.url()); add('outside requests', at, q.url()); } });
  p.on('pageerror', e => add('script errors', at, e.message));
  await p.goto(url + '#' + s); await p.evaluate(() => document.fonts.ready);
  if (shots) { // one tall screen at 390, so the bar sits at the page's end; a panel open over the page keeps the phone's own height
    if (phone && !await p.evaluate(() => !!document.querySelector('#sheet.on'))) await p.setViewportSize({ width: 390, height: await p.evaluate(() => document.documentElement.scrollHeight) });
    await p.screenshot({ fullPage: true, path: path.join(shots.dir, shotName(s, w)) });
    await p.setViewportSize({ width: w, height: phone ? 844 : 900 }); await p.evaluate(() => scrollTo(0, 0));
  }
  const mix = await mixed(p);
  if (['list-staff', 'list-filter'].includes(s)) { // again after each status, each sort and each fold is pressed, as a person would
    const press = sel => p.evaluate(sel => { const e = document.querySelector(sel); if (e) e.click(); return !!e; }, sel), shut = () => p.evaluate(() => {
      const seen = e => e.getBoundingClientRect().height > 0, n = {}; document.querySelectorAll('#content [data-ticket]').forEach(e => { if (seen(e)) n[e.dataset.status] = (n[e.dataset.status] || 0) + 1; });
      return { n, top: [...document.querySelectorAll('.vw button')].filter(seen).map(b => b.textContent.trim()).join() }; });
    const say = async (what, sorted) => (await mixed(p, sorted)).forEach(x => mix.push(`after ${what}: ${x}`));
    for (const st of ['incoming', 'diagnosing', 'evaluating', 'resolving', 'escalated', 'pending', 'verifying', 'resolved', 'all']) { await press(`.vw [data-st=${st}]`); await say(st); }
    if (s === 'list-staff') {
      const was = await shut();
      for (const st of Object.keys(was.n)) {
        const sel = `#content [data-fold=${st}]`;
        if (!await press(sel)) { mix.push(`the ${st} section doesn't fold`); continue; }
        const now = await shut(), rest = { ...was.n }; delete rest[st];
        if (now.n[st] || JSON.stringify(now.n) !== JSON.stringify(rest)) mix.push(`folding ${st} doesn't hide just its own rows`);
        if (now.top !== was.top) mix.push(`folding ${st} changes the counts`);
        if (await p.evaluate(x => document.querySelector(x)?.getAttribute('aria-expanded'), sel) !== 'false') mix.push(`the folded ${st} section doesn't say it is folded`);
        await press(sel);
        if (JSON.stringify((await shut()).n) !== JSON.stringify(was.n)) mix.push(`${st} doesn't open again`);
      }
      await press('[data-fold=all]'); if (Object.keys((await shut()).n).length) mix.push('Fold all leaves rows');
      await press('[data-fold=all]'); if (JSON.stringify((await shut()).n) !== JSON.stringify(was.n)) mix.push("Open all doesn't bring the rows back");
    }
    const sorts = await p.evaluate(() => document.querySelectorAll('[data-sort]').length); if (!sorts) mix.push('no sort choice has data-sort');
    for (let k = 0; k < sorts; k++) { await p.evaluate(k => document.querySelectorAll('[data-sort]')[k]?.click(), k); await say(`sort ${k + 1}`, true); }
    await p.evaluate(() => { localStorage.clear(); sessionStorage.clear(); }).catch(() => {}); await p.goto('about:blank'); await p.goto(url + '#' + s); await p.evaluate(() => document.fonts.ready);
  }
  mix.forEach(x => add('statuses', at, x));
  if (s === 'list-staff') { // whole rows, clear of the header above and the bar below
    const n = await p.evaluate(() => { const bar = document.querySelector('.bar'), end = Math.min(innerHeight, bar && bar.getClientRects().length ? bar.getBoundingClientRect().top : innerHeight);
      return [...document.querySelectorAll('#content [data-ticket]')].filter(e => { const b = e.getBoundingClientRect(); return b.height > 0 && b.bottom <= end; }).length; });
    if (n < ROWS[w]) add('first screen', at, `${n} whole rows, not ${ROWS[w]} (rows are found by data-ticket)`);
  }
  if (phone && CHOICES.includes(s)) {
    const over = await p.evaluate(() => { const bar = document.querySelector('.bar'), end = bar && bar.getClientRects().length ? bar.getBoundingClientRect().top : innerHeight, c = [...document.querySelectorAll('#content .cho')]; return c.length < 2 ? 'fewer than two choices' : Math.round(c[1].getBoundingClientRect().bottom - end); });
    if (typeof over === 'string' || over > 0) add('first screen', at, typeof over === 'string' ? over : `the second choice ends ${over}px under the bar`);
  }
  // Tab: the skip link first, then the content, and focus can be seen
  await p.keyboard.press('Tab');
  if (!await p.evaluate(() => document.activeElement.matches('.skip') && document.activeElement.getBoundingClientRect().top >= 0)) add('keyboard', at, 'the first Tab is not a visible "Skip to content"');
  await p.keyboard.press('Enter'); await p.keyboard.press('Tab');
  const f = await p.evaluate(() => { const e = document.activeElement, c = getComputedStyle(e); return { in: !!e.closest('#content'), ring: c.outlineStyle !== 'none' && parseFloat(c.outlineWidth) >= 2 }; });
  if (!f.in) add('keyboard', at, 'Tab after the skip link does not land in the content');
  if (!f.ring) add('keyboard', at, 'focus is not visible');
  await p.evaluate(() => { document.activeElement.blur(); scrollTo(0, 0); });
  for (const pass of ['as opened', 'every fold open']) {
    if (pass !== 'as opened') { const opened = await p.evaluate(() => { let n = 0; document.querySelectorAll('#content details:not(.hm)').forEach(d => { d.open = true; n++; }); document.querySelectorAll('#content .ev[hidden],#content tr.d[hidden]').forEach(e => { e.hidden = false; n++; }); return n; }); note.folds += opened; }
    const x = await p.evaluate(wide); if (x > 0) add('sideways scroll', `${at}, ${pass}`, x + 'px');
    const r = await p.evaluate(look, phone);
    r.small.forEach(v => add('text under 12px', at, v)); r.cut.forEach(v => add('text cut mid-word', `${at}, ${pass}`, v)); r.targets.forEach(v => add('targets under 30px', at, v));
    r.over.forEach(v => add('text on text', `${at}, ${pass}`, v));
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
  // Esc closes whatever a press opened, and focus goes back
  await p.evaluate(() => show());
  for (const sel of phone ? ['.bar .more', '#content [data-more]'] : ['#content .hm > summary', '#content [data-more]']) {
    const o = p.locator(sel).first(); if (!await o.count() || !await o.isVisible()) continue;
    const open = () => p.evaluate(() => document.querySelectorAll('#sheet.on,#content .hm[open],#more:not([hidden])').length);
    const was = await open(); await o.click(); if (await open() === was) { if (!was) add('Esc', at, `${sel} opens nothing`); continue; }
    if (was) continue; // it was open, and the press closed it
    await p.keyboard.press('Escape'); if (await open()) add('Esc', at, `${sel} stays open`);
    else if (!await p.evaluate(q => document.activeElement === document.querySelector(q), sel)) add('Esc', at, `focus doesn't go back to ${sel}`);
  }
  if (await p.locator('#xp, #content [role=dialog]').count()) { await p.keyboard.press('Escape'); await p.waitForTimeout(30); if (await p.evaluate(k => document.querySelector('#xp, #content [role=dialog]') && location.hash === '#' + k, s)) add('Esc', at, 'the open box stays open'); await p.goto(url + '#' + s); }
  const b = await p.evaluate(pressAll); note.links += b.links; b.undrawn.forEach(x => note.undrawn.add(x));
  b.bad.forEach(x => add('paths', at, x));
  b.dead.forEach(x => add('dead buttons', at, `"${x}" does nothing`)); b.silent.forEach(x => add('greyed without a reason', at, `"${x}" says nothing`));
  await ctx.close();
}

/** What is wrong with the list's statuses as the page stands now; sorted: a column's order replaces priority and tier. */
const mixed = (p, sorted = false) => p.evaluate(sorted => { // the statuses in 0184's order, never mixed (Jason, move 22354)
    const ORDER = ['incoming', 'diagnosing', 'evaluating', 'resolving', 'escalated', 'pending', 'verifying', 'resolved'], out = [], seen = e => e.getBoundingClientRect().height > 0;
    const old = document.body.innerText.match(/Needs me|Running now \d|Changed since yesterday/); if (old) out.push(`still says "${old[0]}"`);
    const top = [...document.querySelectorAll('.vw button')].filter(seen); if (!top.length) return out;
    const names = top.map(b => b.dataset.st); if (names.join() !== ['all', ...ORDER].join()) out.push(`the top row is ${names.join(', ')}`);
    const num = b => +(b.textContent.match(/\d+/) || [NaN])[0], n = Object.fromEntries(top.map(b => [b.dataset.st, num(b)])), sum = ORDER.reduce((a, k) => a + (k === 'resolved' ? 0 : n[k]), 0); // Resolved is done, not open (move 20669)
    if (n.all !== sum) out.push(`All open is ${n.all}, and the statuses add up to ${sum}`);
    const on = top.find(b => b.getAttribute('aria-pressed') === 'true')?.dataset.st, rows = [...document.querySelectorAll('#content [data-ticket]')].filter(seen);
    let was = null;
    for (const e of rows) {
      const hid = e.dataset.private !== undefined, words = e.innerText.toLowerCase(), st = ORDER.indexOf(e.dataset.status);
      if (st >= 0 && !words.includes(e.dataset.status)) out.push(`${e.dataset.ticket} doesn't say ${e.dataset.status}`);
      if (!hid && !words.includes(['', 'critical', 'urgent', 'due', 'routine'][+e.dataset.pri] || '?')) out.push(`${e.dataset.ticket} doesn't say its priority`);
      const k = hid ? [st, 9, 0] : sorted ? [st, 1, -1] : [st, +e.dataset.pri, -e.dataset.tier];
      if (k[0] < 0 || !hid && (!(k[1] >= 1 && k[1] <= 4) || !(k[2] <= -1 && k[2] >= -5))) { out.push(`${e.dataset.ticket} has no status, priority or tier`); continue; }
      if (on === 'all' && e.dataset.status === 'resolved') out.push(`${e.dataset.ticket} is resolved, under all open`);
      if (on && on !== 'all' && e.dataset.status !== on) out.push(`${e.dataset.ticket} is ${e.dataset.status}, under ${on}`);
      if (was && (k[0] - was[0] || k[1] - was[1] || k[2] - was[2]) < 0) out.push(`${e.dataset.ticket} is out of order: status, then priority, then tier`);
      was = k;
    }
    return out; }, sorted);

/** Presses its way along one path, as a person would, and waits for the result. */
async function follow(browser, url, [s, steps, end], w) {
  const at = `${s} ${w}`, ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, timezoneId: 'UTC', reducedMotion: 'reduce' }), p = await ctx.newPage();
  await p.goto(url + '#' + s);
  const pressed = [], first = await p.evaluate(() => +(document.querySelector('.vw button[aria-pressed=true]')?.textContent.match(/\d+/) || [NaN])[0]);
  for (const step of steps) {
    if (step.type) { await (step.into ? p.getByLabel(step.into) : p.locator('#content textarea:visible')).first().fill(step.type, { timeout: 3000 }).catch(() => add('paths', at, 'no box to type in')); continue; }
    const b = p.locator('#content button:visible:not([aria-disabled=true]), .bar button:visible:not([aria-disabled=true]), #sheet button:visible:not([aria-disabled=true])').filter({ hasText: step });
    const more = p.locator('.bar .more:visible');
    for (let k = 0; k < 15 && !await b.count(); k++) { // the page may still be sending; on a phone the button may be under All actions
      if (w === 390 && k === 8 && await more.count()) await more.click({ timeout: 1000 }).catch(() => {});
      await p.waitForTimeout(200);
    }
    if (!await b.count()) { add('paths', at, `after ${pressed.join(', ') || 'opening'}, there is no working button ${step}`); return ctx.close(); }
    pressed.push(String(step)); await b.first().click({ timeout: 3000 }).catch(() => add('paths', at, `${step} can't be pressed`));
  }
  const now = () => p.evaluate(() => ({ at: location.hash.slice(1), text: (document.querySelector('#content')?.innerText || ''), view: document.querySelector('.vw button[aria-pressed=true]')?.textContent || '', count: +(document.querySelector('.vw button[aria-pressed=true]')?.textContent.match(/\d+/) || [NaN])[0] }));
  const wrong = x => end.down !== undefined && x.count !== first - end.down ? `the count went from ${first} to ${x.count}, not down by ${end.down}` : end.view && !end.view.test(x.view) ? `the view is "${x.view}", not ${end.view}` : end.at && x.at !== end.at ? `ends at ${x.at}, not ${end.at}` : end.says && !end.says.test(x.text) ? `doesn't say ${end.says}` : end.gone && end.gone.test(x.text) ? `still says "${x.text.match(end.gone)[0]}"` : end.count !== undefined && x.count !== end.count ? `the count is ${x.count}, not ${end.count}` : '';
  let said; for (let k = 0; k < 25; k++) { said = wrong(await now()); if (!said) break; await p.waitForTimeout(200); }
  if (said) add('paths', at, `${pressed.join(', ')}: ${said}`);
  await ctx.close();
}

/** Every state of one page. pick: only these; shots: 'write', 'compare' or nothing. */
async function run(browser, page, readme, { pick, shots: how } = {}) {
  const shots = how && { how, dir: fs.mkdtempSync(path.join(os.tmpdir(), 'shots2487-')) };
  fails = {}; outside = new Set(); note = { header: 0, folds: 0, links: 0, undrawn: new Set() };
  const url = 'file://' + page + '?bare', p0 = await browser.newPage(); await p0.goto(url);
  const states = await p0.evaluate(() => Object.keys(S)); await p0.close();
  const told = [...readme.matchAll(/^\|\s*`#([\w-]+)`\s*\|[^|]*\|\s*`([\w-]+)`/gm)];   // the README's table is the list to answer to, not the page's own
  for (const [, s, f] of told) { if (!states.includes(s)) add('states', s, 'in the README, not on the page'); if (f !== shotName(s, 0).slice(0, -6)) add('states', s, `the README names the shot ${f}`); }
  for (const s of states) if (!told.some(x => x[1] === s)) add('states', s, 'on the page, not in the README');
  const jobs = states.filter(s => !pick || pick.includes(s)).flatMap(s => [[s, 1280], [s, 390]]), total = jobs.length;
  await Promise.all(Array.from({ length: 6 }, async () => { for (let j; (j = jobs.shift());) await one(browser, url, j, shots); }));
  const ways = PATHS.filter(x => !pick || pick.includes(x[0])).flatMap(x => [[x, 1280], [x, 390]]);
  for (const [x] of ways) if (!states.includes(x[0])) add('paths', x[0], 'the state is gone');
  await Promise.all(Array.from({ length: 6 }, async () => { for (let j; (j = ways.shift());) if (states.includes(j[0][0])) await follow(browser, url, ...j); }));
  const nd = (readme.split(/^## Not drawn/m)[1] || '').split(/^## /m)[0]; // only what the README lists may say "Not drawn"
  for (const x of note.undrawn) if (!nd.includes('`' + x + '`')) add('not drawn', 'README', `"${x}" isn't listed`);
  if (shots) { // shots.py keeps them small, and compares them with what the page draws now
    if (how === 'write' && !pick) fs.rmSync(SHOTS, { recursive: true, force: true });
    if (how === 'write') execFileSync('python3', [path.join(here, 'shots.py'), 'keep', shots.dir, SHOTS]);
    for (const l of execFileSync('python3', [path.join(here, 'shots.py'), 'compare', shots.dir, SHOTS], { encoding: 'utf8' }).split('\n').filter(Boolean)) add('shots', l.split(': ')[0], l.split(': ').slice(1).join(': ') + ': run --shots');
    fs.rmSync(shots.dir, { recursive: true });
  }
  if (shots && !pick) for (const f of fs.readdirSync(SHOTS)) if (!states.some(s => [1280, 390].some(w => shotName(s, w) === f))) add('shots', f, 'no state has this shot');
  return { states, total };
}

/** Each fault goes into a copy of the page, and the check must name it: its kind, and words only the planted fault has. */
async function self(browser, html, readme) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'check2487-')), css = x => h => h.replace('</style>', x + '</style>'), js = x => h => h.replace('</script></body>', x + '</script></body>');
  const drawOn = (s, x) => js(`;{const old=S['${s}'][2];S['${s}'][2]=()=>{const h=document.createElement('div');h.innerHTML=old();const c=h.querySelector('#content');${x};return h.innerHTML};nav=0;show()}`);
  const draw = x => drawOn('t6-running', x);
  const put = x => draw(`c.insertAdjacentHTML('beforeend',${JSON.stringify(x)})`);
  const button = (words, more = '') => put(`<button type="button" ${more} style="min-height:44px;font-size:14px">${words}</button>`);
  const faults = [ // kind, words in its report, the change, the states to open
    ['states', /t5-fail/, js(`;delete S['t5-fail']`)], ['states', /new-one/, js(`;S['new-one']=S['t6-running']`)],
    ['sideways scroll', /px$/, put('<div style="width:2000px">wide</div>')], ['text under 12px', /tiny words/, put('<p style="font-size:10px">tiny words</p>')],
    ['contrast', /faint words/, put('<p style="color:#ccc;background:#fff;font-size:14px">faint words</p>')], ['targets under 30px', /small 1/, put('<a href="#" style="display:inline-block;width:10px;overflow:visible;height:12px;line-height:12px">small 1</a>')],
    ['emoji', /./, put('<h3>\u{1F600} hello</h3>')], ['text cut mid-word', /playbooks/, put('<p style="width:30px;word-break:break-all">playbooks</p>')],
    ['text on text', /One line of words/, put('<div style="height:40px"><p style="margin:0">One line of words</p><p style="margin:-16px 0 0">Another line of words</p></div>')],
    ['bar covering content', /under the bar/, css('#content,#app,body,main{padding-bottom:0!important;margin-bottom:0!important}'), ['t5-review']],
    ['first screen', /whole rows/, css('#content [data-ticket]{height:300px}'), ['list-staff']], ['first screen', /second choice/, css('#content .cho{min-height:500px}'), ['t5-decide']],
    ['keyboard', /Skip to content/, js(`;document.head.insertAdjacentHTML('beforeend','<style>.skip{display:none!important}</style>')`)],
    ['Esc', /stays open/, js(`;addEventListener('keydown',e=>{if(e.key==='Escape')e.stopImmediatePropagation()},true)`), ['x-reply']],
    ['greyed without a reason', /Planted grey/, button('Planted grey', 'aria-disabled="true"')], ['dead buttons', /Planted dead/, button('Planted dead')],
    ['paths', /isn't a state/, button('Planted way', 'data-go="nowhere"')], ['paths', /goes nowhere/, put('<a class="b" href="#" style="min-height:44px">Planted link</a>')],
    ['paths', /ends at t5-changes-sent/, h => h.replaceAll('data-then="t5-approved"', 'data-then="t5-changes-sent"'), ['t5-yes']], ['paths', /ends at t5-sending/, h => h.replaceAll('data-then="t5-approved"', ''), ['t5-yes']],
    ['paths', /no working button/, h => h.replaceAll("B('Approve the playbooks',{fill:1", "B('Approve the playbooks',{why:'Planted',fill:1"), ['t5-yes']],
    ['statuses', /still says/, put('<p>Needs me</p>')], ['statuses', /under escalated/, drawOn('list-escalated', `{const r=c.querySelector('[data-status=escalated]');if(r)r.dataset.status='pending'}`), ['list-escalated']],
    ['statuses', /doesn't fold/, drawOn('list-staff', `c.querySelectorAll('[data-fold=escalated]').forEach(e=>e.remove())`), ['list-staff']],
    ['statuses', /doesn't say its priority/, drawOn('list-escalated', `{const r=c.querySelector('[data-status=escalated]');if(r)r.dataset.pri=2}`), ['list-escalated']],
    ['statuses', /out of order/, drawOn('list-escalated', `{const r=[...c.querySelectorAll('[data-status=escalated]')].pop();if(r)r.dataset.pri=1,r.dataset.tier=5}`), ['list-escalated']],
    ['statuses', /add up to/, drawOn('list-staff', `{const b=h.querySelector('.vw [data-st=pending]');if(b)b.innerHTML=b.innerHTML.replace(/\\d+/,'999')}`), ['list-staff']],
    ['not drawn', /Planted undrawn/, button('Planted undrawn', 'data-undrawn="planted"')],
    ['outside requests', /example.invalid/, put('<img src="https://example.invalid/x.png" alt="" width="40" height="40">')], ['script errors', /planted/, js(`;setTimeout(()=>{throw new Error('planted')},0)`)],
  ];
  let missed = 0; const f = path.join(dir, 'page.html');
  for (const [k, words, change, pick = ['t6-running']] of faults) {
    const bad = change(html); fs.writeFileSync(f, bad); await run(browser, f, readme, { pick });
    const said = (fails[k] ?? []).find(x => words.test(x)), hit = bad !== html && said; if (!hit) missed++; console.log(`${hit ? 'ok  ' : 'MISS'} ${k}: ${(said ?? 'not reported').slice(0, 120)}`);
  }
  fs.writeFileSync(f, html.replace('</script></body>', `;{const old=S['t6-running'][2];S['t6-running'][2]=()=>old().replace('Mark done','Mark gone');nav=0;show()}</script></body>`)); await run(browser, f, readme, { pick: ['t6-running'], shots: 'compare' });
  if (!(fails.shots ?? []).length) { missed++; console.log('MISS shots: a changed page matches the old shot'); } else console.log('ok   shots: ' + fails.shots[0]);
  fs.rmSync(dir, { recursive: true }); console.log(missed ? `${missed} faults not reported` : 'Every planted fault is reported'); return missed;
}

const t0 = Date.now(), browser = await chromium.launch(), readme = fs.readFileSync(path.join(here, 'README.md'), 'utf8');
let bad = 0;
if (has('--self')) bad = await self(browser, fs.readFileSync(PAGE, 'utf8'), readme);
else {
  const { states, total } = await run(browser, PAGE, readme, { pick: only, shots: has('--shots') ? 'write' : 'compare' });
  console.log(`${only ? only.length + ' of ' : ''}${states.length} states at 1280 and 390 (${total} pages), each as opened and with every fold open (${note.folds} folds)`);
  for (const k of KINDS) { const v = [...new Set(fails[k] ?? [])]; bad += v.length; console.log(`${v.length ? 'FAIL' : 'ok  '} ${k}: ${v.length}`); v.slice(0, 12).forEach(x => console.log('       ' + x)); }
  console.log(`Not counted: ${note.header} targets under 30px in the admin frame, which this ticket doesn't change; ${note.links} links to pages that aren't drawn`);
  if (note.undrawn.size) console.log('Says it is not drawn: ' + [...note.undrawn].join('; '));
  if (!only) {
    const f = path.join(here, 'result.json'), h = x => createHash('sha256').update(fs.readFileSync(path.join(here, x))).digest('hex');
    if (bad) fs.rmSync(f, { force: true });
    else fs.writeFileSync(f, JSON.stringify({ passed: 'All pass', states: states.length, pages: total, folds: note.folds, kinds: KINDS, files: Object.fromEntries(['support-queue-2487.html', 'README.md', 'check.mjs', 'shots.py', ...fs.readdirSync(SHOTS).sort().map(x => 'shots/' + x)].map(x => [x, h(x)])) }, null, 1) + '\n');
  }
  console.log(`${bad ? bad + ' to fix' : only ? 'These states pass; run it without --only for the whole page' : 'All pass'}, ${((Date.now() - t0) / 1000).toFixed(1)} s`);
}
await browser.close();
process.exit(bad ? 1 : 0);
