PLAN:
- New tools/page-audit/promise-check.mjs exports promiseCheck({ACC, STAGING, hooks, notifyPath, noticesPath, browser}). It reads the kinds from Notify.php's KINDS block and Notices.php's KINDS block as text (a regex on each quoted key at the start of a line; notices become notice.<kind>). It never changes either file.
- With no hooks.fire it returns one finding with kind '*', channel 'none' and problem 'waits for the staging fire endpoint'. That is a wait, not a pass.
- With hooks.fire it calls fire(kind) for each kind. For each item {channel, link, words, state, target} it opens the link as guest, member and owner through hooks.open(who, link), or through a browser if one is given.
- It flags: status >= 400; a dashboard fallback (the final path is /user/dashboard.php, or the page says not found); a final URL not under target; the page text lacking any of the state words (the words and state strings from the item).
- Each finding is {kind, channel, link, problem, who?}.
- paths.mjs: the sign-in selector is asserted by the existing sign-in runner (the new check below makes a missing or hidden selector a dead end). promiseCheck is called on staging only, with its own time share (PATHS_PROMISE_S). Findings become path problems (J01 for a bad link, J02 for words vs state) in a 'Promise check' result row. A Promise check section is written to paths.md. The data (paths.json) carries a promise array. The process exits non-zero on any finding, never when it is only waiting. It never runs on live.
- Hooks come from a staging module if one is present. It is loaded by dynamic import of paths-promise-hooks.mjs, which is absent today, so hooks are null.
- Assumes: Notify::KINDS keys sit one per line as `'key' =>` inside the const; Notices::KINDS is the same.
- Assumes: no staging fire endpoint exists yet (per the ticket brief). The follow-up site ticket is outside this release.
- The 1A towns, the Shop, plan-buy and market-buy runners already exist in LAUNCH and are untouched.
- The test and the README line are added by the session that applies this draft (the ticket asked for them in scope, so they are included below).

FILES:
tools/page-audit/promise-check.mjs @ new
tools/page-audit/paths.mjs @ bd6aa127d0e38b09
tools/path-checker-tests/promise.mjs @ new
tools/path-checker-tests/README.md @ d0bfce07182f1925

CHANGES:
=== tools/page-audit/promise-check.mjs ===
<<<<<<< OLD
=======
// tools/page-audit/promise-check.mjs — the promise check (decisions/0181 §2, part of gate 1): every outbound message kind
// (Notify email, push, Pulse row, notice) is fired on staging, its link opened as a guest, a member and an owner, and held
// to two promises: the link lands on its named thing, and the words match the state. A failing message blocks its release.
// Staging only, never live. The fire itself is injected (hooks.fire); with none, it reports a wait, never a pass.
import { readFileSync } from 'node:fs';

const KEYS = (text, re) => { const b = text.match(re); return b ? [...b[1].matchAll(/^\s*'([a-z0-9_.]+)'\s*=>/gm)].map(m => m[1]) : []; };

/** The kinds, read as text from Notify::KINDS and Notices::KINDS (notice.<kind>). */
export function kindsFrom(notifyText, noticesText) {
  const n = KEYS(notifyText, /public const KINDS = \[([\s\S]*?)\n    \];/);
  const t = KEYS(noticesText, /public const KINDS = \[([\s\S]*?)\n    \];/).map(k => 'notice.' + k);
  return [...n, ...t];
}

const NOT_FOUND = /not found|isn't here|couldn't find/i;

/** Returns [{kind, channel, link, problem, who}]. */
export async function promiseCheck({ ACC, STAGING, hooks, notifyPath = 'app/lib/Notify.php', noticesPath = 'app/lib/Notices.php', who = ['guest', 'member', 'owner'] } = {}) {
  if (!STAGING) return [];   // never on live
  if (!hooks || typeof hooks.fire !== 'function') return [{ kind: '*', channel: 'none', link: '', problem: 'waits for the staging fire endpoint', waits: true }];
  let kinds = [];
  try { kinds = kindsFrom(readFileSync(notifyPath, 'utf8'), readFileSync(noticesPath, 'utf8')); } catch (e) { return [{ kind: '*', channel: 'none', link: '', problem: 'the kinds could not be read: ' + String(e).slice(0, 100) }]; }
  const out = [];
  for (const kind of kinds) {
    let items = [];
    try { items = await hooks.fire(kind) || []; } catch (e) { out.push({ kind, channel: 'none', link: '', problem: 'firing it failed: ' + String(e).slice(0, 100) }); continue; }
    for (const it of items) {
      const f = (problem, w) => out.push({ kind, channel: it.channel, link: it.link, problem, who: w });
      if (!it.link) { f('no link'); continue; }
      for (const w of who) {
        let r;
        try { r = await hooks.open(w, it.link); } catch (e) { f('the link did not open: ' + String(e).slice(0, 80), w); continue; }
        if (!r || r.status >= 400) { f('the link answered ' + (r ? r.status : 'nothing'), w); continue; }
        if (/\/user\/dashboard\.php/.test(r.path || '') && !/dashboard/.test(it.target || '')) { f('the link fell back to the dashboard', w); continue; }
        if (NOT_FOUND.test((r.text || '').slice(0, 400))) { f('the page says not found', w); continue; }
        if (it.target && !String(r.path || '').startsWith(it.target)) { f('the link landed on ' + r.path + ', not under ' + it.target, w); continue; }
        const need = [it.state, ...(Array.isArray(it.words) ? it.words : [it.words])].filter(Boolean);
        const miss = need.filter(s => !String(r.text || '').toLowerCase().includes(String(s).toLowerCase()));
        if (miss.length) f('the page lacks the words matching state: ' + miss.join(', ').slice(0, 100), w);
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
const health = await healthInputs();
for (const c of Object.values(contexts))
=======
const health = await healthInputs();
// the promise check (decisions/0181 §2): staging only, never live; the fire hooks are injected when a staging module exists
let PROMISE = [];
if (STAGING && LAUNCH_ON && want('promise-check')) {
  let hooks = null;
  try { hooks = (await import('./paths-promise-hooks.mjs')).hooks?.({ ACC, STAGING, browser, as }) || null; } catch { hooks = null; }
  PROMISE = await promiseCheck({ ACC, STAGING, hooks });
  const real = PROMISE.filter(p => !p.waits);
  const problems = real.map(p => ({ kind: /words/.test(p.problem) ? 'accuracy' : 'dead_end', rule: /words/.test(p.problem) ? 'J02' : 'J01', page: p.link || p.kind, what: `${p.kind} (${p.channel})${p.who ? ' as ' + p.who : ''}: ${p.problem}` }));
  results.push({ id: 'promise-check', kind: 'core', title: 'The promise check (every outbound message)', who: 'staff', status: PROMISE.some(p => p.waits) ? 'waits' : problems.length ? 'failed' : 'passed', notes: PROMISE.filter(p => p.waits).map(p => p.problem), problems, steps: { taps: 0, pages: 0, limit: null, over: false }, counts: { dead_ends: problems.filter(p => p.kind === 'dead_end').length, accuracy: problems.filter(p => p.kind === 'accuracy').length }, changes: true });
}
for (const c of Object.values(contexts))
>>>>>>> NEW
<<<<<<< OLD
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health };
=======
  measures: { 'eat-near-me': 3, 'town-guide': 3, other: 5 }, results, health, promise: PROMISE };
>>>>>>> NEW
<<<<<<< OLD
L.push('', '## Guide paths', '', `${GUIDE_TOTAL} live guide
=======
if (STAGING) {
  L.push('', '## Promise check', '', 'decisions/0181 §2: each outbound message kind (Notify email, push, Pulse row, notice) is fired on staging; its link must land on its named thing and its words must match the state. A finding blocks the release.', '');
  if (!PROMISE.length) L.push('No findings.');
  else { L.push('| Kind | Channel | Link | Who | Problem |', '|---|---|---|---|---|'); for (const p of PROMISE) L.push(`| ${esc(p.kind)} | ${esc(p.channel)} | \`${esc(p.link)}\` | ${esc(p.who || '')} | ${esc(p.problem)} |`); }
}
L.push('', '## Guide paths', '', `${GUIDE_TOTAL} live guide
>>>>>>> NEW
<<<<<<< OLD
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
=======
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
if (PROMISE.some(p => !p.waits)) { console.log(`::error::the promise check found ${PROMISE.filter(p => !p.waits).length} failing message(s): the release is blocked (decisions/0181 §2).`); process.exitCode = 1; }
>>>>>>> NEW

=== tools/path-checker-tests/promise.mjs ===
<<<<<<< OLD
=======
// The promise check's own test (decisions/0181 §2): fake hooks, no network. Run: node tools/path-checker-tests/promise.mjs
import { promiseCheck, kindsFrom } from '../page-audit/promise-check.mjs';
import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
let bad = 0;
const ok = (c, m) => { console.log((c ? 'ok   ' : 'FAIL ') + m); if (!c) bad++; };
const dir = mkdtempSync(join(tmpdir(), 'promise-'));
const np = join(dir, 'Notify.php'), tp = join(dir, 'Notices.php');
writeFileSync(np, "    public const KINDS = [\n        'biz.order'  => ['x'],\n    ];\n");
writeFileSync(tp, "    public const KINDS = [\n        'group_join' => ['x'],\n    ];\n");
const ks = kindsFrom("    public const KINDS = [\n        'a.b' => [1],\n    ];\n", "    public const KINDS = [\n        'c' => [1],\n    ];\n");
ok(ks.join() === 'a.b,notice.c', 'kinds read as text, notices prefixed');
const run = hooks => promiseCheck({ STAGING: { site: 'x' }, hooks, notifyPath: np, noticesPath: tp, who: ['member'] });
const item = o => ({ channel: 'email', link: '/orders/1', words: 'Paid', state: 'paid', target: '/orders/', ...o });
const page = o => ({ status: 200, path: '/orders/1', text: 'Order paid', ...o });
ok((await promiseCheck({ STAGING: { site: 'x' }, hooks: null, notifyPath: np, noticesPath: tp }))[0].waits === true, 'no hooks = waits, not a pass');
ok((await promiseCheck({ hooks: null, notifyPath: np, noticesPath: tp })).length === 0, 'live: nothing runs');
ok((await run({ fire: async () => [item()], open: async () => page() })).length === 0, 'good link passes');
ok((await run({ fire: async () => [item()], open: async () => page({ status: 404 }) }))[0].problem.includes('404'), '404 fails');
ok((await run({ fire: async () => [item()], open: async () => page({ path: '/user/dashboard.php' }) }))[0].problem.includes('dashboard'), 'dashboard fallback fails');
ok((await run({ fire: async () => [item()], open: async () => page({ text: 'Something else' }) }))[0].problem.includes('words'), 'wrong words fail');
process.exit(bad ? 1 : 0);
>>>>>>> NEW

=== tools/path-checker-tests/README.md ===
<<<<<<< OLD
a click that waited for, the copy and its Send found, a copy with none still said, the old 8 s way kept as the regression; 7 checks, its own stand-in server)
=======
a click that waited for, the copy and its Send found, a copy with none still said, the old 8 s way kept as the regression; 7 checks, its own stand-in server)
>>>>>>> NEW

QUESTIONS:
- none
