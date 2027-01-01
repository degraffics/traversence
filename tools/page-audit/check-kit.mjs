// tools/page-audit/check-kit.mjs — what the browser checks share (decisions/0145): the site, the test accounts from the
// CHECK_ACCOUNTS block, signing in as a member (with the checks' token past the human check) or as staff (password and
// a two-step code made from the login's key), and a browser context that's never counted as a visit.
// Used by rendered.mjs (the page checks) and paths.mjs (the paths). Nothing here changes anything on the site.
import { createHmac } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export const SITE = (process.env.SITE || 'https://traversence.com').replace(/\/$/, '');
export let ACC = null;
try { ACC = process.env.CHECK_ACCOUNTS ? JSON.parse(process.env.CHECK_ACCOUNTS) : null; } catch { console.log('::warning::CHECK_ACCOUNTS isn\'t valid JSON: signed-out checks only.'); }
export const CHECK_TOKEN = ACC?.health_token || process.env.HEALTH_TOKEN || '';
// staging (decisions/0145 Phase 3): its address, viewing password (HTTP Basic) and own health token join the block once
// Jason presses Set up staging; the same test sign-ins work there
export const STAGING = ACC?.staging?.site ? { site: String(ACC.staging.site).replace(/\/$/, ''), user: ACC.staging.user || '', password: ACC.staging.password || '', token: ACC.staging.health_token || '' } : null;
export const UA = 'Traversence site checks (support@traversence.com)';

function base32(s) { const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''; for (const c of s.toUpperCase().replace(/[^A-Z2-7]/g, '')) bits += a.indexOf(c).toString(2).padStart(5, '0'); const out = []; for (let i = 0; i + 8 <= bits.length; i += 8) out.push(parseInt(bits.slice(i, i + 8), 2)); return Buffer.from(out); }
export function totp(secret, step = Math.floor(Date.now() / 30000)) {
  const b = Buffer.alloc(8); b.writeUInt32BE(Math.floor(step / 2 ** 32), 0); b.writeUInt32BE(step >>> 0, 4);
  const h = createHmac('sha1', base32(secret)).update(b).digest(); const o = h[19] & 15;
  return String((((h[o] & 127) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3]) % 1e6).padStart(6, '0');
}

// A sign-in that couldn't reach the site (#284, 2026-12-10): a dropped or refused connection, a page that navigated while it
// was read, a timeout, or the host's bot check (409 humans_, research/bluehost-bot-check-2026-11-15.md) is staging's network,
// never the site's answer: one such request failed #369's, #380's, #469's and #472's whole look for an account while every
// other account signed in. It's tried again, SIGNIN_TRIES times in all, SIGNIN_WAIT_S apart, and if it still can't reach the
// site the error starts "unreachable:" so the look says "couldn't judge", never "can't sign in after" (beforeafter.mjs). A
// site that answers and refuses (a 4xx or 5xx, wrong code or password) is never retried here: that's a real answer.
// Staging's own "Database connection failed" (its database down while the site answers, #2079) is the same: staging's trouble, not the account's.
// Both numbers are Thresholds settings (ba_signin_tries, ba_signin_wait_s; their defaults stand until Tier 4 authorizes them
// on #284), sent by the site with the look's dispatch; these defaults are the same numbers, for the checks run without one.
export const TRANSIENT = /unreachable:|socket hang up|ECONNRESET|ECONNREFUSED|ETIMEDOUT|EAI_AGAIN|EPIPE|net::ERR_(CONNECTION_(REFUSED|RESET|CLOSED|TIMED_OUT|ABORTED|FAILED)|EMPTY_RESPONSE|NETWORK_CHANGED|TIMED_OUT|NAME_NOT_RESOLVED|ADDRESS_UNREACHABLE|INTERNET_DISCONNECTED|SOCKET_NOT_CONNECTED)|Execution context was destroyed|Timeout \d+ms exceeded|Database connection failed|humans_\d+|bot check \(409 humans_\)/;
export const transient = e => TRANSIENT.test(String(e?.message ?? e ?? ''));
const num = (v, d) => { if (v === undefined || String(v).trim() === '') return d; const n = Number(v); return Number.isFinite(n) && n >= 0 ? n : d; };
export const SIGNIN_TRIES = Math.max(1, Math.floor(num(process.env.BA_SIGNIN_TRIES, 3)));
export const SIGNIN_WAIT_S = num(process.env.BA_SIGNIN_WAIT_S, 20);
const sleep = ms => new Promise(r => setTimeout(r, ms));
/** fn tried SIGNIN_TRIES times while it fails to reach the site (transient), SIGNIN_WAIT_S apart; any other error at once. */
export async function reaching(what, fn, o = {}) {
  const tries = o.tries ?? SIGNIN_TRIES, waitMs = o.waitMs ?? SIGNIN_WAIT_S * 1000;
  for (let t = 1; ; t++) {
    try { return await fn(t); } catch (e) {
      if (!transient(e)) throw e;
      const first = String(e?.message ?? e).split('\n')[0].slice(0, 140);
      if (t >= tries) throw new Error(`unreachable: ${what} couldn't reach the site in ${tries} tr${tries === 1 ? 'y' : 'ies'} (${first})`);
      console.log(`${what}: couldn't reach the site (${first}); trying again in ${Math.round(waitMs / 1000)} s (${t + 1} of ${tries})`);
      await sleep(waitMs);
    }
  }
}

/** A member signs in through the API (the checks' token skips the human check for a check+…@ address). */
export async function memberIn(ctx, a, site = SITE, token = CHECK_TOKEN, o = {}) {
  await reaching(`member sign-in ${a.email}`, async () => {
    const s = await ctx.request.get(`${site}/api/auth/session.php`);
    const body = await s.text();
    if (s.status() === 409 && /humans_\d+/.test(body)) throw new Error('the host\'s bot check (409 humans_)');   // before PHP: not the site's answer
    let csrf = ''; try { csrf = JSON.parse(body).csrf_token || ''; } catch { throw new Error(`member sign-in ${a.email}: the session answered ${s.status()} ${body.slice(0, 120)}`); }
    const r = await ctx.request.post(`${site}/api/auth/login.php`, { headers: { 'X-CSRF-Token': csrf, 'X-Check-Token': token, 'Content-Type': 'application/json' }, data: { email: a.email, password: a.password } });
    const txt = r.ok() ? '' : await r.text();
    if (r.status() === 409 && /humans_\d+/.test(txt)) throw new Error('the host\'s bot check (409 humans_)');
    if (!r.ok()) throw new Error(`member sign-in ${a.email}: ${r.status()} ${txt.slice(0, 160)}`);
  }, o);
}

// The site takes each two-step code once: a code from a 30-second step at or before the login's last used one is
// refused as "That code doesn't match" (StaffLogin::totpMatch, totp_last_step). The checks sign the same staff logins in
// several times a run (rendered, tools, load, paths), so a step is never reused here: the last one used per login is
// kept, in this process and in a file the run's other steps share, and a sign-in waits for the next step if needed.
const STEP_FILE = join(tmpdir(), 'tv-staff-steps.json');
const readSteps = () => { try { return JSON.parse(readFileSync(STEP_FILE, 'utf8')) || {}; } catch { return {}; } };
async function freshStep(id) {
  const last = Number(readSteps()[id] || 0);
  let step = Math.floor(Date.now() / 30000);
  if (step <= last) { await new Promise(r => setTimeout(r, (last + 1) * 30000 - Date.now() + 400)); step = Math.floor(Date.now() / 30000); }
  const all = readSteps(); all[id] = step; try { writeFileSync(STEP_FILE, JSON.stringify(all)); } catch {}
  return step;
}

/** A staff login signs in on the admin's page: staff ID and password, then the two-step code (a fresh step; once more on
 * the next step if another check took this one). A request that can't reach the site is tried again (reaching(), #284),
 * without spending one of the code's tries. */
// sm-liveread-concurrency (incident 2027-01-01 16:41): the site's sign-in limit answers "Too many tries" (AuthThrottled:
// "Wait N minute(s)"; StaffLogin's lock: "Try again after 4:57 pm" or "Try again later", LOCK_MINUTES 15). Each further
// try while it holds is one more failure, so a sign-in stops at that answer and says how long it holds (seconds).
export const THROTTLE = /Too many tries/i;
export const LOCK_S = 15 * 60;   // StaffLogin::LOCK_MINUTES, the longest the site's answer can mean
export function throttleWait(text, now = new Date()) {
  const t = String(text || '');
  if (!THROTTLE.test(t)) return 0;
  const m = /Wait\s+(\d{1,3})\s+minute/i.exec(t);
  if (m) return Math.max(60, Math.min(+m[1], 60) * 60);
  const c = /after\s+(\d{1,2}):(\d{2})\s*(am|pm)/i.exec(t);
  if (c) {   // the server's own clock: read as UTC; anything past the lock's length means another zone, so the lock's length
    const h = (+c[1] % 12) + (/pm/i.test(c[3]) ? 12 : 0);
    const at = Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), h, +c[2]);
    const s = Math.ceil((at - now.getTime()) / 1000) + 60;   // its minute is whole: the minute after it
    if (s > 0 && s <= LOCK_S + 60) return s;
  }
  return LOCK_S;
}
/** The last two-step step another runner used for this login (live-read-signin.mjs: the earlier run's sign-in). */
export function noteStep(id, step) {
  const all = readSteps(); if (Number(all[id] || 0) >= step) return;
  all[id] = step; try { writeFileSync(STEP_FILE, JSON.stringify(all)); } catch {}
}
const alertText = async (p) => ((await p.locator('p.no[role=alert], [data-tv-flash], [data-tv-status="bad"]').first().innerText().catch(() => '')) || '');

export async function staffIn(ctx, a, site = SITE, o = {}) {
  const p = await ctx.newPage();
  // up to 8 steps, starting after a random 0–25 s (the session manager, 2026-11-28: #331–#333's looks ran at once on other
  // runners, each spent the same one-time code and all but one failed to sign in; a step file can't reach another runner)
  await sleep(o.jitterMs ?? Math.floor(Math.random() * 25000));
  // the code box, read without throwing while the page navigates (#380's look: "page.$: Execution context was destroyed",
  // the 6th digit's auto-send or the password step reloading as it was read)
  const codeBox = async () => { for (let i = 0; i < 3; i++) { const n = await p.locator('#code').count().catch(() => -1); if (n >= 0) return n > 0; await p.waitForLoadState('domcontentloaded').catch(() => {}); } return false; };
  try {
    for (let tries = 0; tries < 8; tries++) {   // 8 (was 5, 2026-12-04): runs for different releases overlap and spend each other's one-time code; each retry waits for the next step
      if (!(await codeBox())) {
        await reaching(`staff sign-in ${a.staff_id}`, async () => {
          await p.goto(`${site}/admin/login.php`, { waitUntil: 'domcontentloaded' });
          if (/humans_\d+/.test(await p.content().catch(() => '')) && !(await p.locator('#sid').count().catch(() => 0))) throw new Error('the host\'s bot check (409 humans_)');
          await p.fill('#sid', a.staff_id); await p.fill('#pw', a.password);
          await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }), p.click('button.b')]);   // the password step reloads the page with the code box
        }, o);
      }
      if (!(await codeBox())) break;
      const code = totp(a.totp, await freshStep(a.staff_id));
      // the code box sends itself on the 6th digit (js/code-link.js, 3f A11, 2026-11-22), so wait for that first; press
      // Sign in only if the page is still on the code step with the code in it (an older page, or the script not loaded)
      await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 10000 }).catch(() => {}), p.fill('#code', code)]);
      // the 6th digit's auto-send navigates while we look (live-read run 47393680512: "page.$: Execution context was destroyed"), so let the page settle and read it without throwing
      await p.waitForLoadState('domcontentloaded').catch(() => {});
      if ((await p.locator('#code').count().catch(() => 0)) && (await p.inputValue('#code').catch(() => '')) === code) await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {}), p.click('button.b')]);
      if (!/\/admin\/login\.php/.test(p.url())) break;
      if (THROTTLE.test(await alertText(p))) break;   // the site's limit: another try is another failure
    }
    const ok = !/\/admin\/login\.php/.test(p.url());
    const full = ok ? '' : await alertText(p), said = full.slice(0, 160);
    if (!ok) { const e = new Error(`staff sign-in ${a.staff_id} didn't get past the sign-in page${said ? ': ' + said : ''}`); e.throttled = throttleWait(full); throw e; }
  } finally { await p.close().catch(() => {}); }
}

/** A fresh browser context for the checks: never counted as a visit; on staging, with its viewing password. */
export async function checkContext(browser, opts = {}) {
  const site = opts.site || SITE; const token = opts.token ?? CHECK_TOKEN;
  const ctx = await browser.newContext({ userAgent: UA, extraHTTPHeaders: token ? { 'X-Check-Token': token } : {},
    ...(opts.staging ? { httpCredentials: { username: opts.staging.user, password: opts.staging.password } } : {}), ...(opts.context || {}) });
  await ctx.addCookies([{ name: 'tv_nocount', value: '1', url: site }]);   // the checks are never counted as visits
  return ctx;
}
