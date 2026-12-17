// tools/page-audit/capacity-test.mjs — CAPACITY (#107, B.6): how many visitors the server serves at once, measured on staging.
// 50 signed-out visitors at once (CAPACITY_VISITORS), each reading the key public pages (GET only), TTFB per request.
// Writes site-audit/results/capacity.json: median and p95 TTFB, errors, the date. Target (a suggestion to 0181 gate 4,
// Tier 4 to confirm): median TTFB under 500 ms with no errors.
//   CHECK_ACCOUNTS='{"staging":{…}}' node tools/page-audit/capacity-test.mjs        (staging only: it refuses any other site)
// Read-only: no sign-in, no posts, no clicks. Staging is a safe copy (Frontier::off keeps W0 asleep there), so the run
// measures visitor pages only; the busy-hours window it ran in is recorded from CAPACITY_BUSY (the Thresholds values) beside it.
import { writeFileSync, mkdirSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { STAGING, UA } from './check-kit.mjs';

export const TARGET = { median_ms: 500, errors: 0, source: 'a suggestion to decisions/0181 gate 4 (#107, B.6); Tier 4 executive to confirm' };
export const PAGES = (process.env.CAPACITY_PAGES || '/,/discovery.php,/get-local.php,/faq.php').split(',').map((s) => s.trim()).filter(Boolean);

export const pct = (xs, p) => { const a = xs.filter((x) => typeof x === 'number' && isFinite(x)).sort((x, y) => x - y); return a.length ? a[Math.min(a.length - 1, Math.max(0, Math.ceil(p * a.length) - 1))] : null; };
export const median = (xs) => pct(xs, 0.5);

/** One GET: TTFB is the time to the response headers; the body is drained so the connection is done. */
export async function hit(base, path, auth, timeoutMs = 30000) {
  const t0 = performance.now();
  try {
    const r = await fetch(base + path, { headers: { 'User-Agent': UA, ...(auth ? { Authorization: auth } : {}) }, signal: AbortSignal.timeout(timeoutMs), redirect: 'follow' });
    const ttfb = performance.now() - t0; await r.arrayBuffer();
    return { path, status: r.status, ttfb, error: r.status >= 500 || r.status === 429 || r.status === 401 || r.status === 403 ? 'HTTP ' + r.status : null };
  } catch (e) { return { path, status: 0, ttfb: null, error: String(e.message || e) }; }
}

/** The numbers for a set of hits, and whether they meet the target. */
export function summarize(hits) {
  const ok = hits.filter((h) => !h.error), t = ok.map((h) => h.ttfb);
  const errors = hits.length - ok.length, med = median(t), p95 = pct(t, 0.95);
  return { requests: hits.length, errors, median_ttfb_ms: med === null ? null : Math.round(med), p95_ttfb_ms: p95 === null ? null : Math.round(p95),
    result: errors === TARGET.errors && med !== null && med < TARGET.median_ms ? 'pass' : 'fail' };
}

export async function run(base, auth, visitors = 50) {
  const started = Date.now();
  const per = await Promise.all(Array.from({ length: visitors }, async () => { const out = []; for (const p of PAGES) out.push(await hit(base, p, auth)); return out; }));
  const hits = per.flat(), byPage = {};
  for (const p of PAGES) byPage[p] = summarize(hits.filter((h) => h.path === p));
  return { ...summarize(hits), visitors, pages: PAGES, by_page: byPage, seconds: Math.round((Date.now() - started) / 100) / 10 };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  if (!STAGING) { console.log('::error::CAPACITY runs on staging only: CHECK_ACCOUNTS has no staging block.'); process.exit(2); }
  const visitors = Math.max(1, Math.min(200, +(process.env.CAPACITY_VISITORS || 50)));
  const auth = STAGING.user ? 'Basic ' + Buffer.from(`${STAGING.user}:${STAGING.password}`).toString('base64') : '';
  const m = await run(STAGING.site, auth, visitors);
  const doc = { version: 1, check: 'CAPACITY', ticket: 107, site: STAGING.site, generated_at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'), target: TARGET,
    busy_window: process.env.CAPACITY_BUSY || null, ...m,
    run_url: process.env.GITHUB_RUN_ID ? `${process.env.GITHUB_SERVER_URL}/${process.env.GITHUB_REPOSITORY}/actions/runs/${process.env.GITHUB_RUN_ID}` : null };
  const dir = process.env.RESULTS_DIR || 'site-audit/results'; mkdirSync(dir, { recursive: true });
  writeFileSync(`${dir}/capacity.json`, JSON.stringify(doc, null, 1) + '\n');
  console.log(`CAPACITY ${m.result}: ${m.requests} requests, ${m.errors} errors, median ${m.median_ttfb_ms} ms, p95 ${m.p95_ttfb_ms} ms`);
}
