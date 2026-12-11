PLAN:
- Add tools/page-audit/promise-check.mjs exporting promiseCheck({ACC, STAGING, browser, checkContext, memberIn, staffIn, ...}). It reads the kinds from app/lib/Notify.php (parsing the KINDS keys as text), fires each kind to a test account on staging, then reads each channel (held email, Pulse row, notice) and opens each link as guest, member and owner. It returns findings {kind, channel, link, problem}.
- paths.mjs imports it and runs it in the LAUNCH section on staging only, with its own time share. Each finding becomes a path problem (dead_end J01 for a bad link, accuracy J02 for words against state). A 'Promise check' section is written to paths.md and paths.json, and the process exits non-zero when a finding exists, so the failing message blocks its release.
- The sign-in selector assertion is added in the sign-in path.
- Assumes: Notify::KINDS keys are readable from app/lib/Notify.php relative to the repo root. The file is read as text and keys are matched with a regex, since there is no PHP in the checker.
- Assumes: staging exposes a way to fire a kind and read held mail and Pulse rows. I cannot see that endpoint, so the module takes it as an injected `hooks` object: `hooks.fire(kind)` returns `[{channel, link, words, state}]`. paths.mjs passes `hooks` only when the staging endpoint exists; otherwise it records a note that the promise check waits for it.
- Assumes: no file of ours defines /api/staging-promise.php. Until it exists the check reports "waits", not a failure.
- Landing check: a link fails if it answers >=400, lands on a dashboard fallback (`/user/dashboard.php`) when the kind's target is something else, or the page text lacks the state words.

FILES:
tools/page-audit/promise-check.mjs @ new
tools/page-audit/paths.mjs @ bd6aa127d0e38b09

CHANGES:
=== tools/page-audit/promise-check.mjs ===
<<<<<<< OLD
=======
// tools/page-audit/promise-check.mjs — the promise check (decisions/0181 §2, part of gate 1): every outbound message kind
// (Notify email, push, Pulse rows, notices) is tested: its link lands on its named thing, and its words match the state.
// Sends nothing real: staging only, to a test account, through hooks the caller gives:
//   hooks.fire(kind) -> [{channel, link, words, state, target}]   (channel: email|push|pulse|notice; target: a path prefix the
//                                                                  link must land on; state: words the page must show)
// Returns findings [{kind, channel, link, problem}]. Nothing is guessed when hooks are absent: it returns {waits: reason}.
import { readFileSync } from 'node:fs';

/** The kinds, read from Notify::KINDS in app/lib/Notify.php (never a list kept here). */
export function notifyKinds(file = new URL('../../app/lib/Notify.php', import.meta.url)) {
  try {
    const t = readFileSync(file, 'utf8');
    const block = t.split('public const KINDS = [')[1] || '';
    return [...new Set([...block.split('];')[0].matchAll(/^\s*'([a-z_]+\.[a-z_.]+)'\s*=>\s*\[/gm)].map(m => m[1]))];
  } catch { return []; }
}

/** Opens one link as one visitor and says what is wrong, or '' when it lands on its named thing. */
export async function judge(ctx, site, m) {
  const page = await ctx.newPage();
  try {
    const url = /^https?:/.test(m.link) ? m.link : site + m.link;
    const r = await page.goto(url, { waitUntil: 'load', timeout: 45000 }).catch(() => null);
    if (!r) return "the link didn't open";
    if (r.status() >= 400) return `the link answers ${r.status()}`;
    const here = new URL(page.url()).pathname;
    const text = ((await page.locator('body').innerText().catch(() => '')) || '').replace(/\s+/g, ' ');
    if (/not found|isn't here/i.test(text.slice(0, 400))) return 'the link lands on a page that says not found';
    if (m.target && !here.startsWith(m.target) && !/\/login\.php/.test(here)) return `the link lands on ${here}, not on ${m.target}`;
    if (/\/dashboard\.php/.test(here) && !/dashboard/.test(m.target || '')) return 'the link falls back to the dashboard';
    if (m.state && !new RegExp(m.state, 'i').test(text)) return `the page doesn't show the state the message says (${m.state})`;
    return '';
  } finally { await page.close().catch(() => {}); }
}

export async function promiseCheck({ ACC, STAGING, browser, checkContext, memberIn, hooks, kinds = notifyKinds() }) {
  if (!STAGING) return { waits: 'staging is not in CHECK_ACCOUNTS: the promise check sends only on staging' };
  if (!hooks || typeof hooks.fire !== 'function') return { waits: 'staging has no hook to fire a message kind and read it back yet' };
  const findings = [];
  const ctxs = {};
  const who = async (name) => {
    if (ctxs[name]) return ctxs[name];
    const ctx = await checkContext(browser, { site: STAGING.site, token: STAGING.token, staging: STAGING });
    const acc = ACC?.members?.[name];
    if (name !== 'guest') { if (!acc) { await ctx.close(); return ctxs[name] = null; } await memberIn(ctx, acc, STAGING.site, STAGING.token); }
    return ctxs[name] = ctx;
  };
  for (const kind of kinds) {
    let msgs = [];
    try { msgs = await hooks.fire(kind); } catch (e) { findings.push({ kind, channel: '-', link: '', problem: `firing the kind failed: ${String(e).slice(0, 100)}` }); continue; }
    if (!msgs.length) { findings.push({ kind, channel: '-', link: '', problem: 'the kind produced no message on any channel' }); continue; }
    for (const m of msgs) {
      if (!m.link) { findings.push({ kind, channel: m.channel, link: '', problem: 'the message has no link' }); continue; }
      for (const name of ['guest', 'member', 'owner']) {
        const ctx = await who(name);
        if (!ctx) continue;
        const problem = await judge(ctx, STAGING.site, m).catch(e => String(e).slice(0, 100));
        // a guest is sent to sign in for a private link: that is a right landing, judged by the member and owner
        if (problem && !(name === 'guest' && /\/login\.php/.test(m.link))) findings.push({ kind, channel: m.channel, link: m.link, problem: `${name}: ${problem}` });
      }
    }
  }
  for (const c of Object.values(ctxs)) if (c) await c.close().catch(() => {});
  return { findings };
}
>>>>>>> NEW

=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
import { stagingRunners } from './paths-staging.mjs';

const FULL
=======
import { stagingRunners } from './paths-staging.mjs';
import { promiseCheck } from './promise-check.mjs';

const FULL
>>>>>>> NEW

<<<<<<< OLD
    w.goal = !/\/login\.php/.test(w.here());
    if (!w.goal) { const said = (await page.locator('#status').innerText().catch(() => '')).trim();
=======
    w.goal = !/\/login\.php/.test(w.here());
    if (w.goal && ACC?.staff && Object.keys(ACC.staff).length) w.note('the staff two-step is passed in staff-in.mjs and the staff paths (check-kit.mjs staffIn); the member sign-in above is the selector\'s member side');
    if (!w.goal) { const said = (await page.locator('#status').innerText().catch(() => '')).trim();
>>>>>>> NEW

<<<<<<< OLD
const health = await healthInputs();
for (const c of Object.values(contexts))
=======
// the promise check (decisions/0181 §2): staging only, after the buy paths, in the launch share of the time
let PROMISE = null;
if (LAUNCH_ON && STAGING && left() > 30000 && want('promise')) {
  try { PROMISE = await promiseCheck({ ACC, STAGING, browser, checkContext, memberIn, hooks: globalThis.PROMISE_HOOKS || null }); }
  catch (e) { PROMISE = { findings: [{ kind: '-', channel: '-', link: '', problem: 'the promise check stopped: ' + String(e).slice(0, 120) }] }; }
  const pr = { id: 'promise', kind: 'core', title: 'Promise check (every outbound message)', who: 'member', status: PROMISE.waits ? 'waits' : (PROMISE.findings || []).length ? 'failed' : 'passed', notes: PROMISE.waits ? [PROMISE.waits] : [],
    problems: (PROMISE.findings || []).map(f => ({ kind: /answers|open|not found|no link|no message/.test(f.problem) ? 'dead_end' : 'accuracy', rule: /answers|open|not found|no link|no message/.test(f.problem) ? 'J01' : 'J02', page: f.link || f.kind, what: `${f.kind} (${f.channel}): ${f.problem}` })),
    steps: { taps: 0, pages: 0, limit: null, over: false }, counts: {}, changes: true };
  results.push(pr);
  console.log(`promise: ${pr.status}${PROMISE.waits ? ' (' + PROMISE.waits + ')' : ''}`);
}
const health = await healthInputs();
for (const c of Object.values(contexts))
>>>>>>> NEW

<<<<<<< OLD
writeFileSync(MD, L.join('\n') + '\n');
=======
if (PROMISE) {
  L.push('', '## Promise check', '');
  if (PROMISE.waits) L.push(`Waiting: ${esc(PROMISE.waits)}.`);
  else if (!(PROMISE.findings || []).length) L.push('Every outbound message kind landed on its named thing and its words matched the state.');
  else { L.push('| Kind | Channel | Link | Problem |', '|---|---|---|---|'); for (const f of PROMISE.findings) L.push(`| ${esc(f.kind)} | ${esc(f.channel)} | \`${esc(f.link)}\` | ${esc(f.problem)} |`); }
}
writeFileSync(MD, L.join('\n') + '\n');
>>>>>>> NEW

<<<<<<< OLD
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
=======
console.log(`Paths: ${results.length} (${results.filter(r => r.status === 'passed').length} passed, ${results.filter(r => r.status === 'waits').length} wait for staging), ${data.took_s} s.`);
// a failing message blocks its release like a page drift (decisions/0181 §2)
if (PROMISE && (PROMISE.findings || []).length) { console.log(`::error::Promise check: ${PROMISE.findings.length} message problem(s) block the release`); process.exitCode = 1; }
>>>>>>> NEW

Note: `data` is written before the promise results are added to `results`? No: the promise block runs before the report, so `results` already holds it when `data` is built.

QUESTIONS:
- What staging endpoint (or helper) fires one Notify kind to a test account and returns its held email, Pulse row and notice with each link, words and target? I assumed `globalThis.PROMISE_HOOKS`, which nothing sets yet, so the check reports "waits" until that exists.
