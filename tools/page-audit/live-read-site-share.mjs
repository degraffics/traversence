// tools/page-audit/live-read-site-share.mjs — #2541: live-read's read=site-share. /api/site-share.php (#2534; Back-Office staff, read-only)
// read in the test Executive's signed-in page, GET only, ?hours=N (1 to 720, default 1). Kept as site-share.json (the artifact); the log gets
// numbers only, 'CHECK VALUE site-share share <site> <total>' (sm-liveread-words: the repository is public, so the JSON never goes in a log;
// tools/page-audit/live_read_words.py reads the line and deletes the run's log). Test: tools/release-tests/live-read-site-share-test.py.
import { shareLines } from './live-read-checks.mjs';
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
export function logLines(res, hours) {   // sm-liveread-words: numbers only, the repository is public (the JSON stays in the artifact)
  if (res.status !== 200 || !res.json || typeof res.json !== 'object' || res.json.ok === false) {
    const why = res.error || (res.json && res.json.error && (res.json.error.message || res.json.error)) || 'no answer';   // the endpoint's own refusal, never its data
    return { ok: false, lines: [`::error::${ENDPOINT}?hours=${hours} answered HTTP ${res.status}: ${String(why).slice(0, 200)}`, 'CHECK FAIL site-share share'] };
  }
  const lines = shareLines(res.json);
  return { ok: lines[0].startsWith('CHECK PASS'), lines };
}
