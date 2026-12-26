// tools/page-audit/live-read-site-share.mjs — #2541: live-read's read=site-share. /api/site-share.php (#2534; Back-Office staff, read-only)
// read in the test Executive's signed-in page, GET only, ?hours=N (1 to 720, default 1). Kept as site-share.json; its counts go in a
// ::notice; the JSON itself goes to the log only with to_log (base64, as queue.json: GitHub masks the JSON secret's '{' runs, #151), and
// the session deletes the run's log once read (ADR condition 2, move 22716). Test: tools/release-tests/live-read-site-share-test.py.
export const ENDPOINT = '/api/site-share.php';

export function hoursOf(v) {   // -> 1..720, or null for anything else ('' is the default, 1)
  const s = String(v ?? '').trim();
  if (s === '') return 1;
  if (!/^\d{1,3}$/.test(s)) return null;
  const n = +s;
  return n >= 1 && n <= 720 ? n : null;
}

// run in the signed-in page from its source alone (live-read.mjs evals toString()): it names no module constant (Release & QA, move 22726); fetch is the page's: its cookie is the test Executive's): -> { status, json } or { status, error }
export async function readSiteShare(hours, f = fetch) {
  let r;
  try { r = await f(`/api/site-share.php?hours=${hours}`, { method: 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } }); } catch (e) { return { status: 0, error: String(e) }; }
  const text = await r.text();
  try { return { status: r.status, json: JSON.parse(text) }; } catch { return { status: r.status, error: `not JSON (${text.slice(0, 80).replace(/\s+/g, ' ')})` }; }
}

// what the run's log says: -> { lines, ok }
export function logLines(res, hours, toLog) {
  if (res.status !== 200 || !res.json || typeof res.json !== 'object' || res.json.ok === false) {
    const why = res.error || (res.json && res.json.error && (res.json.error.message || res.json.error)) || 'no answer';
    return { ok: false, lines: [`::error::${ENDPOINT}?hours=${hours} answered HTTP ${res.status}: ${String(why).slice(0, 200)}`] };
  }
  const counts = Object.entries(res.json).filter(([, v]) => typeof v === 'number' || (typeof v === 'string' && v.length <= 120 && /\d/.test(v)));
  const lines = [`::notice title=Site share (${hours} h)::${counts.map(([k, v]) => `${k} ${v}`).join(' · ') || 'no counts in the answer'}`];
  if (toLog) {
    const b = Buffer.from(JSON.stringify(res.json)).toString('base64'); const n = Math.max(1, Math.ceil(b.length / 60000));
    lines.push('=== SITE-SHARE BEGIN ===');
    for (let i = 0; i < n; i++) lines.push(`SITESHAREB64 ${i + 1}/${n} ` + b.slice(i * 60000, (i + 1) * 60000));
    lines.push('=== SITE-SHARE END ===');
  }
  return { ok: true, lines };
}
