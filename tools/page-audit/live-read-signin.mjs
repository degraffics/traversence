// tools/page-audit/live-read-signin.mjs — live-read.yml's "Sign in (one run at a time)" step (sm-liveread-concurrency, incident
// 2027-01-01 16:41). It waits for this run's turn (live-read-turn.mjs: no earlier live-read run still signing in), signs in each test
// login the read will use, once, and keeps each one's browser state in SIGNED_IN (the runner's temp folder: never uploaded, never
// in OUT, gone with the runner); live-read.mjs then reads with that state and signs nothing in itself. The reads run in parallel.
// The site's sign-in limit ("Too many tries"): waited out for the time it states, with a growing margin, at most 3 tries and
// WAIT_MAX_S in all; past that the step ends with one CHECK FAIL line (numbers only, no page words: the repository is public).
import { chromium } from 'playwright';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { ACC, staffIn, checkContext, noteStep } from './check-kit.mjs';
import { waitTurn, backoff } from './live-read-turn.mjs';

const READ = String(process.env.READ || '').trim();
const AS = READ === 'founder' || String(process.env.AS || '').trim() === 'founder' ? 'founder' : 'executive';
const DIR = process.env.SIGNED_IN || '';
const num = (v, d) => (Number.isFinite(+v) && String(v).trim() !== '' ? +v : d);
const TURN_MAX_S = num(process.env.TURN_MAX_S, 900), WAIT_MAX_S = num(process.env.WAIT_MAX_S, 1080);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
if (!DIR) { console.log('::error::SIGNED_IN (the folder for the signed-in state) is not set'); process.exit(1); }
mkdirSync(DIR, { recursive: true });

// the logins this read uses: its own (AS), and for verify the other one when a Done-when page names it (live-read.mjs's otherPage)
const who = [AS];
if (READ === 'verify' && process.env.DW_PAGES && existsSync(process.env.DW_PAGES)) {
  try { for (const d of JSON.parse(readFileSync(process.env.DW_PAGES, 'utf8')).pages || []) if ((d.who === 'founder' || d.who === 'executive') && !who.includes(d.who)) who.push(d.who); } catch {}
}
const logins = who.filter((w) => ACC?.staff?.[w]);
if (!logins.length) { console.log('sign-in: CHECK_ACCOUNTS has none of the logins this read uses; live-read.mjs says which'); process.exit(0); }

const turn = await waitTurn({ maxS: TURN_MAX_S });
if (!turn.ok) {
  console.log(`CHECK FAIL sign-in turn: earlier live reads still signing in after ${turn.waited} s (runs ${turn.ahead.map((a) => a.id).join(', ')}); start this read again when they end`);
  process.exit(1);
}

const browser = await chromium.launch();
let spent = 0;
try {
  for (const w of logins) {
    const a = ACC.staff[w];
    if (turn.step) noteStep(a.staff_id, turn.step);   // the earlier run's last two-step step: never reused here
    for (let n = 1; ; n++) {
      const ctx = await checkContext(browser, { context: { viewport: { width: 1280, height: 900 } } });
      try {
        await staffIn(ctx, a, undefined, { jitterMs: 0 });   // the turn replaces the random start
        await ctx.storageState({ path: join(DIR, `${w}.json`) });
        console.log(`sign-in: ${w} signed in${n > 1 ? ` on try ${n}` : ''}`);
        break;
      } catch (e) {
        const held = e.throttled || 0;
        if (!held && w !== AS) { console.log(`::warning::sign-in: the test ${w} couldn't sign in (${String(e.message || e).slice(0, 160)}); its Done-when pages are said as not read`); break; }
        if (!held) {   // not the limit: said once, and no more tries (each failed code counts toward the limit)
          console.log(`::error::sign-in: the test ${w} couldn't sign in (${String(e.message || e).slice(0, 160)})`);
          console.log(`CHECK FAIL sign-in: the test ${w} couldn't sign in (not the sign-in limit)`);
          process.exit(1);
        }
        const s = backoff(held, n, spent, WAIT_MAX_S);
        if (s === null) {
          console.log(`CHECK FAIL sign-in throttled: the site's sign-in limit holds about ${held} s more for the test ${w}; this read waited ${spent} s of its ${WAIT_MAX_S} s (start it again after the limit ends)`);
          process.exit(1);
        }
        console.log(`sign-in: the site's sign-in limit holds for the test ${w}; waiting ${s} s (the stated time and a margin), try ${n + 1}`);
        await sleep(s * 1000); spent += s;
      } finally { await ctx.close().catch(() => {}); }
    }
  }
} finally { await browser.close(); }
