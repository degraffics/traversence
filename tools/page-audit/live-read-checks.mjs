// tools/page-audit/live-read-checks.mjs — sm-liveread-words (support move 636; No-go move 1214: the repository is public, so no page's
// words go in a log). A session passes what to check (live-read.yml's `expect` input, EXPECT here) and the run's log says only the
// checked result: one line per page and check, never the page's words.
//   CHECK PASS <page> <key>              the words (or pattern) are on the page (with absent: they aren't)
//   CHECK FAIL <page> <key>
//   CHECK VALUE <page> <key> <n> [<n>…]  a pattern's numbers (its capture groups that are numbers; anything else is withheld)
//   CHECK BAD <key> <why>                a check that couldn't be read (nothing was matched)
//   CHECK UNREAD <page> <key>            a Done-when selector check that couldn't run on the page (never a pass)
// EXPECT is JSON: [{ "key": "share", "page": "site-share", "words": "…" | "pattern": "…", "absent": false, "numbers": false }]
// page: the start of the page's file name (site-share-1280) or a part of its path (/admin/config/register); empty = every page read.
// words: plain text, case and spacing ignored. pattern: a regular expression (case ignored, at most 200 characters).
// Read back with tools/page-audit/live_read_words.py <run id>, which deletes the run's log once read.
export const MAX = 30;
const KEY = /^[A-Za-z0-9._-]{1,40}$/;
const NUM = /^-?\d{1,15}(?:[.,]\d{1,6})?%?$/;
const norm = (s) => String(s ?? '').toLowerCase().replace(/\s+/g, ' ').trim();

export function parseChecks(raw) {   // -> { checks, bad: [[key, why]] }
  if (!String(raw ?? '').trim()) return { checks: [], bad: [] };
  let list; try { list = JSON.parse(raw); } catch { return { checks: [], bad: [['expect', 'not JSON']] }; }
  if (!Array.isArray(list)) list = [list];
  const checks = [], bad = [];
  list.slice(0, MAX).forEach((c, i) => {
    const key = c && KEY.test(String(c.key || '')) ? String(c.key) : `c${i + 1}`;
    if (!c || typeof c !== 'object') return bad.push([key, 'not an object']);
    const words = typeof c.words === 'string' ? norm(c.words) : '';
    let re = null;
    if (typeof c.pattern === 'string' && c.pattern) {
      if (c.pattern.length > 200) return bad.push([key, 'pattern over 200 characters']);
      try { re = new RegExp(c.pattern, 'i'); } catch { return bad.push([key, 'pattern not a regular expression']); }
    }
    if (!words && !re) return bad.push([key, 'neither words nor pattern']);
    checks.push({ key, page: typeof c.page === 'string' ? c.page.slice(0, 200) : '', words, re, absent: c.absent === true, numbers: c.numbers === true && !!re });
  });
  if (list.length > MAX) bad.push(['expect', `over ${MAX} checks: the first ${MAX} were read`]);
  return { checks, bad };
}

export const forPage = (c, name, path) => !c.page || String(name).startsWith(c.page) || String(path || '').includes(c.page);

export function checkLines(checks, name, path, text) {   // -> the log's lines for this page; no word of the page is in them
  const safe = String(name).replace(/[^A-Za-z0-9._-]+/g, '_'), hay = norm(text), out = [];
  for (const c of checks) {
    if (!forPage(c, name, path)) continue;
    const m = c.re ? c.re.exec(String(text ?? '')) : null;
    const found = c.re ? !!m : hay.includes(c.words);
    out.push(`CHECK ${found !== c.absent ? 'PASS' : 'FAIL'} ${safe} ${c.key}`);
    if (c.numbers && m) out.push(`CHECK VALUE ${safe} ${c.key} ${m.slice(1).map((g) => (NUM.test(String(g ?? '').trim()) ? String(g).trim() : '(withheld)')).join(' ') || '(no group)'}`);
  }
  return out;
}

export const badLines = (bad) => bad.map(([k, why]) => `CHECK BAD ${k} ${why}`);

// A Done-when page's words and selector checks (live-read-dw.mjs's shows and checks), as results only: the quoted words and what a check
// saw stay in the artifact (donewhen.json), never in the log. CHECK UNREAD: a check that couldn't run on the page (not a pass).
export function dwLines(name, r) {
  const safe = String(name).replace(/[^A-Za-z0-9._-]+/g, '_'), out = [];
  (r.shows || []).forEach((x, i) => out.push(`CHECK ${x.found ? 'PASS' : 'FAIL'} ${safe} words${i + 1}`));
  (r.checks || []).forEach((c, i) => out.push(`CHECK ${c.ok === true ? 'PASS' : c.ok === false ? 'FAIL' : 'UNREAD'} ${safe} ${KEY.test(String(c.key || '')) ? c.key : 'check' + (i + 1)}`));
  return out;
}

// The site share's answer (/api/site-share.php) as numbers only: CHECK VALUE site-share share <site> <total>
export function shareLines(json) {
  const n = (v) => (typeof v === 'number' && Number.isFinite(v) ? String(v) : null);
  const site = n(json?.site), total = n(json?.all ?? json?.total);
  if (site === null || total === null) return ['CHECK FAIL site-share share'];
  return ['CHECK PASS site-share share', `CHECK VALUE site-share share ${site} ${total}`];
}

// The queue export's size, numbers only: CHECK VALUE queue tickets <open tickets> <release records>
export const queueLines = (q) => [`CHECK ${q && q.n ? 'PASS' : 'FAIL'} queue tickets`, `CHECK VALUE queue tickets ${Number(q?.n) || 0} ${(q?.releases || []).length}`];
