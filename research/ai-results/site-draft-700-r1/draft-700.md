PLAN:
Assumes: Notify::KINDS is a PHP `public const` array in app/lib/Notify.php whose top-level keys are quoted strings at the start of a line (read as text with a regex; the file is not changed). Notices::KINDS keys (seen above) become `notice.<kind>`.
Assumes: no staging endpoint to fire a kind exists yet (decided in the ticket), so `hooks` is injected. With no `hooks.fire`, promiseCheck returns one finding saying it waits for the staging fire endpoint; that is not a pass, and in paths.mjs it is shown as "waits" and does not block.
Assumes: `hooks.fire(kind)` returns [{channel: email|push|pulse|notice, link, words, state, target}]. `target` is a path prefix the link must stay under. `state` is words the landed page must contain (a string or an array).
New tools/page-audit/promise-check.mjs exports promiseCheck({ACC, STAGING, browser, hooks, kinds, budgetMs}) -> [{kind, channel, link, problem}]. It opens each link as guest, member and owner, and flags: status >= 400 (J01), the dashboard fallback, a final URL not under target (J01), and a page lacking the state words (J02).
promiseKinds() reads the keys from the Notify.php and Notices.php text.
paths.mjs, in the LAUNCH section only:
- Assert the sign-in selector, via a new LAUNCH entry "sign-in-selector" (guest, read-only, so it runs on live) that checks the menu offers a visible Sign in link and the login page has #email, #password and #go-in.
- After the guides loop, call promiseCheck on staging only (never on live) with its own time share (PATHS_PROMISE_S), and write the "Promise check" section to paths.md and paths.json.
- Exit non-zero on any real finding so the release is blocked. A "waits" finding does not block.
Tests (tools/path-checker-tests/promise.mjs, README line) are written by the applying session; they are not part of CHANGES here.

FILES:
tools/page-audit/promise-check.mjs @ new
tools/page-audit/paths.mjs @ bd6aa127d0e38b09

CHANGES:
=== tools/page-audit/promise-check.mjs ===
<<<<<<< OLD
=======
// tools/page-audit/promise-check.mjs — the promise check (decisions/0181 §2, part of gate 1): every outbound message kind
// (Notify email, push, Pulse rows, notices) has a link that lands on the thing it names, and words that match the state.
// Runs on staging only; never on live. Reads the kinds from app/lib/Notify.php and app/lib/Notices.php as text.
//
//   promiseCheck({ ACC, STAGING, browser, hooks, kinds }) -> [{ kind, channel, link, problem }]
//
// hooks.fire(kind) -> [{ channel, link, words, state, target }]: the staging fire endpoint (a site release of its own)
// sends the kind to a test account and gives back what it held. With no hooks the check says it waits, never a pass.
import { readFileSync } from 'node:fs';

const keysOf = (file, re) => {
  try { const t = readFileSync(new URL(file, import.meta.url), 'utf8'); const m = t.match(re); return m ? [...m[1].matchAll(/^\s*'([a-z0-9_.]+)'\s*=>/gm)].map(x => x[1]) : []; } catch { return []; }
};
/** The kinds, read as text: Notify::KINDS keys, and notice.<kind> from Notices::KINDS. */
export function promiseKinds() {
  const re = /const\s+KINDS\s*=\s*\[([\s\S]*?)\n\s*\];/;
  const n = keysOf('../../app/lib/Notify.php', re);
  const o = keysOf('../../app/lib/Notices.php', re).map(k => 'notice.' + k);
  return [...new Set([...n, ...o])];
}

const WHO = ['guest', 'member', 'owner'];
const wordsIn = (text, state) => { const a = Array.isArray(state) ? state : (state ? [state] : []); return a.filter(s => !String(text).toLowerCase().includes(String(s).toLowerCase())); };

export async function promiseCheck({ ACC, STAGING, browser, hooks, kinds, budgetMs = 240000, memberIn, checkContext } = {}) {
  const out = [];
  if (!STAGING) return [{ kind: '*', channel: '*', link: '', problem: 'waits: no staging in CHECK_ACCOUNTS (the promise check never runs on live)', waits: true }];
  if (!hooks || typeof hooks.fire !== 'function') return [{ kind: '*', channel: '*', link: '', problem: 'waits for the staging fire endpoint (a staff-only, staging-only endpoint that calls Notify::send to a test account and returns the held email, Pulse row and notice)', waits: true }];
  const t0 = Date.now();
  const site = STAGING.site;
  for (const kind of (kinds || promiseKinds())) {
    if (Date.now() - t0 > budgetMs) { out.push({ kind, channel: '*', link: '', problem: 'waits: the promise check\'s time share ran out before this kind', waits: true }); continue; }
    let sent = [];
    try { sent = await hooks.fire(kind); } catch (e) { out.push({ kind, channel: '*', link: '', problem: 'could not be fired: ' + String(e).slice(0, 100) }); continue; }
    if (!sent || !sent.length) { out.push({ kind, channel: '*', link: '', problem: 'fired, but no message came back' }); continue; }
    for (const m of sent) {
      for (const who of WHO) {
        if (who !== 'guest' && !ACC) continue;
        let ctx;
        try {
          ctx = await checkContext(browser, { site, token: STAGING.token, staging: STAGING });
          if (who !== 'guest') {
            const acct = ACC && ACC.members && ACC.members[who];
            if (!acct) { await ctx.close(); continue; }
            await memberIn(ctx, acct, site, STAGING.token);
          }
          const page = await ctx.newPage();
          const url = String(m.link || '');
          const r = await page.goto(url.startsWith('http') ? url : site + url, { waitUntil: 'load', timeout: 45000 }).catch(() => null);
          const here = page.url().startsWith(site) ? (page.url().slice(site.length) || '/') : page.url();
          const text = ((await page.locator('body').innerText().catch(() => '')) || '').replace(/\s+/g, ' ');
          const add = problem => out.push({ kind, channel: m.channel, link: m.link, who, problem });
          if (!r || r.status() >= 400) add(`the link answers ${r ? r.status() : 'nothing'} (as ${who})`);
          else if (/^\/(user\/dashboard\.php)?\/?(\?|$)/.test(here) && !/^\/(user\/dashboard\.php)?\/?(\?|$)/.test(String(m.target || ''))) add('the link falls back to the dashboard (as ' + who + ')');
          else if (m.target && !here.startsWith(String(m.target))) add(`the link lands on ${here}, not under ${m.target} (as ${who})`);
          else { const miss = wordsIn(text, m.state); if (miss.length) add(`the page doesn't say "${miss.join('", "')}" (the message said: ${String(m.words || '').slice(0, 80)}) (as ${who})`); }
        } catch (e) { out.push({ kind, channel: m.channel, link: m.link, who, problem: 'the check stopped: ' + String(e).slice(0, 100) }); }
        finally { if (ctx) await ctx.close().catch(() => {}); }
      }
    }
  }
  return out;
}
>>>>>>> NEW

=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
import { stagingRunners } from './paths-staging.mjs';
=======
import { stagingRunners } from './paths-staging.mjs';
import { promiseCheck } from './promise-check.mjs';
>>>>>>> NEW

<<<<<<< OLD
// The buying paths (decisions/0181 §1 gate 2): in the QuickBooks sandbox on staging only, as the test accounts, never
=======
// The sign-in selector (decisions/0181 §1 gate 2): the menu offers a visible Sign in, and the sign-in page has its boxes.
// Read-only, so it runs on live.
if (LAUNCH_ON) LAUNCH.push({ id: 'sign-in-selector', kind: 'core', title: 'The sign-in selector is on the page', who: ['guest'], limit: 3, run: async (w, page) => {
  await w.goto('/', 'the home page');
  const SIGN_IN = ['#tv-phone-menu [data-auth="out"] a.tvpm-sin', '#site-menu-panel [data-auth="out"] a.tvn-in', '[data-auth="out"] a.tvpm-sin', '[data-auth="out"] a.tvn-in', '[data-auth="out"] a[href="/login.php"]'];
  const menu = await firstVisible(page, ['#icon-menu-btn', '#tv-main-nav [aria-haspopup]', '#tv-main-nav button[aria-controls]', '#tv-main-nav button']);
  let si = await firstVisible(page, SIGN_IN);
  if (!si && menu) { await w.tap(menu, 'the menu'); await page.waitForTimeout(300); si = await firstVisible(page, SIGN_IN); }
  if (!si) { w.add('dead_end', 'J01', w.here(), 'no visible Sign in in the menu'); await w.shot('nosignin'); return; }
  await w.tap(si, 'Sign in', { nav: true });
  for (const sel of ['#email', '#password', '#go-in']) if (!(await page.locator(sel).count())) w.add('dead_end', 'J01', w.here(), `the sign-in page has no ${sel}`);
  w.goal = /\/login\.php/.test(w.here());
} });

// The buying paths (decisions/0181 §1 gate 2): in the QuickBooks sandbox on staging only, as the test accounts, never
>>>>>>> NEW

<<<<<<< OLD
const health = await healthInputs();
for (const c of Object.values(contexts)) if (c.ctx) await c.ctx.close().catch(() => {});
=======
const health = await healthInputs();
// The promise check (decisions/0181 §2): staging only, never live, with its own time share. Findings are path problems:
// J01 a bad link, J02 words that don't match the state; any finding blocks the release (exit code below).
let promise = [];
if (LAUNCH_ON && STAGING && (!ONLY.length || ONLY.includes('promise'))) {
  try {
    promise = await promiseCheck({ ACC, STAGING, browser, hooks: globalThis.PROMISE_HOOKS || null, budgetMs: 1000 * +(process.env.PATHS_PROMISE_S || 240), memberIn, checkContext });
  } catch (e) { promise = [{ kind: '*', channel: '*', link: '', problem: 'the promise check stopped: ' + String(e).slice(0, 120) }]; }
}
const promiseFails = promise.filter(f => !f.waits);
for (const f of promiseFails) console.log(`::error::promise check ${f.kind} (${f.channel}) ${f.link}: ${f.problem}`);
for (const c of Object.values(contexts)) if (c.ctx) await c.ctx.close().catch(() => {});
>>>>>>> NEW

<<<<<<< OLD
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health };
=======
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health, promise_check: promise };
>>>>>>> NEW

<<<<<<< OLD
const slow = results.flatMap(r => (r.timings || []).map(t => ({ ...t, path: r.title }))).sort((a, b) => b.ms - a.ms).slice(0, 8);
=======
if (LAUNCH_ON) {
  L.push('', '## Promise check', '', 'decisions/0181 §2: each outbound message kind (Notify email, push, Pulse rows, notices) is fired on staging and its link opened as guest, member and owner: it must answer, land on the thing it names, and the page must say what the message said. Never run on live. A failing message blocks its release.', '');
  if (!STAGING) L.push('Waits for staging (not in CHECK_ACCOUNTS).');
  else if (!promise.length) L.push('Not run this time.');
  else {
    L.push('| Kind | Channel | Link | Problem |', '|---|---|---|---|');
    for (const f of promise) L.push(`| ${esc(f.kind)} | ${esc(f.channel)} | \`${esc(f.link)}\` | ${f.waits ? 'waits: ' : ''}${esc(f.problem)} |`);
  }
}
const slow = results.flatMap(r => (r.timings || []).map(t => ({ ...t, path: r.title }))).sort((a, b) => b.ms - a.ms).slice(0, 8);
>>>>>>> NEW

<<<<<<< OLD
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
=======
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
if (promiseFails.length) { console.log(`Promise check: ${promiseFails.length} finding(s): the release is blocked.`); process.exitCode = 1; }
>>>>>>> NEW
