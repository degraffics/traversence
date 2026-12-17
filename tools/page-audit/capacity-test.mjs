// tools/page-audit/capacity-test.mjs — CAPACITY (#107, B.6): how many visitors the server serves at once.
// One run: VISITORS (default 50) signed-out visitors at once, each reading the key pages with plain GETs (read-only: no
// sign-in, no posts, no clicks), on STAGING only (check-kit's STAGING block; refuses the live site). Records the median and
// p95 time to first byte, errors and the date in site-audit/results/capacity.json.
// Target (a suggestion to 0181 gate 4, Tier 4 to confirm): median TTFB under 500 ms with no errors.
// W0's busy-hours pacing (Frontier::settings, indexer_busy_* in Thresholds.php) is recorded as the window's state at the
// run's hour (BUSY_FROM/BUSY_TO/BUSY_X, the Thresholds defaults), so the run shows whether it fell in busy hours.
//   CHECK_ACCOUNTS='{…"staging":{…}}' node tools/page-audit/capacity-test.mjs
// Test hooks: CAPACITY_SITE (a local server, not staging, for tests/dry runs), VISITORS, ROUNDS, PAGES, OUT.
import http from 'node:http';
import https from 'node:https';
import { writeFileSync, mkdirSync } from 'node:fs';
import { dirname } from 'node:path';
import { pathToFileURL } from 'node:url';
import { STAGING, UA } from './check-kit.mjs';

export const TARGET = { median_ttfb_ms: 500, errors: 0 };
export const DEFAULT_PAGES = ['/', '/discovery.php', '/get-local.php', '/login.php'];

export const pct = (a, p) => { if (!a.length) return null; const s = [...a].sort((x, y) => x - y); return s[Math.min(s.length - 1, Math.ceil(p / 100 * s.length) - 1)]; };
/** Is `hour` inside the busy window (Frontier::settings: crosses midnight allowed, equal hours none, x 0 = off)? */
export function inBusy(hour, from, to, x) { return x > 0 && (from < to ? hour >= from && hour < to : from > to && (hour >= from || hour < to)); }

/** One GET: ms to the first byte of the response, status, bytes; the body is drained, never kept. */
export function get(url, auth) {
  return new Promise((res) => {
    const u = new URL(url), t0 = process.hrtime.bigint(), lib = u.protocol === 'https:' ? https : http;
    let ttfb = null, done = false;
    const end = (o) => { if (!done) { done = true; res({ url, ttfb_ms: ttfb, ...o }); } };
    const r = lib.get(u, { headers: { 'User-Agent': UA, Accept: 'text/html', ...(auth ? { Authorization: 'Basic ' + Buffer.from(auth).toString('base64') } : {}) }, timeout: 30000, agent: false }, (m) => {
      ttfb = Number(process.hrtime.bigint() - t0) / 1e6; let n = 0;
      m.on('data', (c) => { n += c.length; }); m.on('end', () => end({ status: m.statusCode, bytes: n, ok: m.statusCode >= 200 && m.statusCode < 400 })); m.on('error', (e) => end({ status: 0, ok: false, error: e.message }));
    });
    r.on('timeout', () => { r.destroy(); end({ status: 0, ok: false, error: 'timeout' }); });
    r.on('error', (e) => end({ status: 0, ok: false, error: e.code || e.message }));
  });
}

/** `visitors` at once; each reads every page in `pages` in turn, `rounds` times. Returns the numbers. */
export async function run({ site, auth, visitors, pages, rounds }) {
  const t0 = Date.now();
  const all = (await Promise.all(Array.from({ length: visitors }, async () => {
    const mine = []; for (let r = 0; r < rounds; r++) for (const p of pages) mine.push(await get(site + p, auth)); return mine;
  }))).flat();
  const good = all.filter((x) => x.ok).map((x) => x.ttfb_ms), bad = all.filter((x) => !x.ok);
  const per = {}; for (const p of pages) { const a = all.filter((x) => x.url === site + p && x.ok).map((x) => x.ttfb_ms); per[p] = { n: a.length, median_ttfb_ms: pct(a, 50) && Math.round(pct(a, 50)), p95_ttfb_ms: pct(a, 95) && Math.round(pct(a, 95)) }; }
  return { visitors, pages, rounds, requests: all.length, seconds: +((Date.now() - t0) / 1000).toFixed(1), errors: bad.length,
    error_sample: bad.slice(0, 5).map((x) => `${x.url} ${x.status || ''} ${x.error || ''}`.trim()),
    median_ttfb_ms: good.length ? Math.round(pct(good, 50)) : null, p95_ttfb_ms: good.length ? Math.round(pct(good, 95)) : null, per_page: per };
}

export function verdict(m) { return m.median_ttfb_ms !== null && m.median_ttfb_ms < TARGET.median_ttfb_ms && m.errors === TARGET.errors ? 'pass' : 'fail'; }

async function main() {
  const local = process.env.CAPACITY_SITE;
  if (!local && !STAGING) { console.log('CAPACITY: no staging in CHECK_ACCOUNTS; it runs on staging only, never the live site.'); process.exit(0); }
  const site = (local || STAGING.site).replace(/\/$/, '');
  const auth = !local && STAGING.user ? `${STAGING.user}:${STAGING.password}` : '';
  const pages = (process.env.PAGES || DEFAULT_PAGES.join(',')).split(',').map((s) => s.trim()).filter(Boolean);
  const m = await run({ site, auth, visitors: Math.max(1, +(process.env.VISITORS || 50)), pages, rounds: Math.max(1, +(process.env.ROUNDS || 3)) });
  const tz = process.env.SITE_TZ || 'America/New_York', now = new Date();
  const hour = +new Intl.DateTimeFormat('en-US', { hour: 'numeric', hour12: false, timeZone: tz }).format(now) % 24;
  const from = +(process.env.BUSY_FROM ?? 9), to = +(process.env.BUSY_TO ?? 21), x = +(process.env.BUSY_X ?? 3);
  const out = { version: 1, check: 'CAPACITY', ticket: 107, generated_at: now.toISOString(), site: local ? 'local test server' : site, staging: !local,
    read_only: true, signed_out: true, target: `median TTFB under ${TARGET.median_ttfb_ms} ms with no errors (a suggestion to 0181 gate 4; Tier 4 to confirm)`,
    result: verdict(m), measured: m, w0_busy_pacing: { thresholds: { indexer_busy_from: from, indexer_busy_to: to, indexer_busy_gap_x: x }, site_tz: tz, site_hour: hour, run_in_busy_hours: inBusy(hour, from, to, x),
      note: 'Frontier::settings() paces W0 in this window; the run records whether it fell inside it. W0\'s own check-in (api/crawl) writes a beat, so this read-only test never calls it.' },
    run_url: process.env.GITHUB_RUN_ID ? `${process.env.GITHUB_SERVER_URL}/${process.env.GITHUB_REPOSITORY}/actions/runs/${process.env.GITHUB_RUN_ID}` : '' };
  const file = process.env.OUT || 'site-audit/results/capacity.json';
  mkdirSync(dirname(file), { recursive: true }); writeFileSync(file, JSON.stringify(out, null, 1) + '\n');
  console.log(`CAPACITY ${out.result}: median ${m.median_ttfb_ms} ms, p95 ${m.p95_ttfb_ms} ms, ${m.errors} errors of ${m.requests} → ${file}`);
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) main();
