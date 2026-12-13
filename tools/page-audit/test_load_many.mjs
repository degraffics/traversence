// tools/page-audit/test_load_many.mjs — #107: load-check.mjs's many-visitors run (LOAD_MODE=many).
// Against a local stand-in server: 50 GETs really start together, TTFB median and p75 are measured, load.json gets the
// "many" rows beside the other modes' rows, a slow or failing page fails the suggested target, and the live site is refused.
//   node tools/page-audit/test_load_many.mjs
import http from 'node:http';
import { mkdtempSync, writeFileSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const dir = mkdtempSync(join(tmpdir(), 'load-many-'));
process.env.RESULTS_DIR = dir;
writeFileSync(join(dir, 'load.json'), JSON.stringify({ results: [{ check: 'LOAD', item: '/', mode: 'light', result: 'pass' }], runs: { light: { id: 'x' } } }));
const L = await import('./load-check.mjs');

let open = 0, peak = 0, seen = 0, auth = '';
const srv = http.createServer((req, res) => {
  open++; peak = Math.max(peak, open); seen++; auth = req.headers.authorization || '';
  const slow = req.url === '/slow/' ? 700 : 40;
  setTimeout(() => { open--; if (req.url === '/broken/') { res.writeHead(500); res.end('no'); } else { res.writeHead(200, { 'content-type': 'text/html' }); res.end('<p>ok</p>'); } }, slow);
});
await new Promise((r) => srv.listen(0, '127.0.0.1', r));
const site = `http://127.0.0.1:${srv.address().port}`;
let n = 0; const ok = (m) => { n++; console.log('ok', m); };

// the live site and anything not staging is refused
assert.match(L.manyTarget({ MANY_SITE: 'https://traversence.com' }, null).refused, /staging only/); ok('the live site is refused');
assert.match(L.manyTarget({ MANY_SITE: 'https://example.com' }, null).refused, /staging only/); ok('a site not staging is refused');
assert.match(L.manyTarget({}, null).refused, /no staging address/); ok('no staging block: refused');
const st = L.manyTarget({}, { site: 'https://staging.example', user: 'u', password: 'p' });
assert.equal(st.auth, 'Basic ' + Buffer.from('u:p').toString('base64')); ok("staging's viewing password is sent");

// median and p75
assert.equal(L.median([5, 1, 3]), 3); assert.equal(L.median([1, 2, 3, 4]), 3); assert.equal(L.p75([1, 2, 3, 4]), 3); ok('median and p75');

// a fast run: 50 at once, 2 rounds, passes the suggested 500 ms and is written beside the light rows
const s = await L.runMany({ MANY_SITE: site, MANY_AUTH: 'Basic dTpw', MANY_AT_ONCE: '50', MANY_ROUNDS: '2', MANY_GAP_MS: '1000', MANY_PAGES: '/,/discovery/' });
assert.equal(seen, 100); ok('100 GETs made (50 × 2)');
assert.ok(peak >= 45, `peak concurrency ${peak}`); ok(`they ran at once (peak ${peak} open together)`);
assert.equal(auth, 'Basic dTpw'); ok('the viewing password went with them');
assert.equal(s.overall.result, 'pass'); assert.ok(s.overall.measured.median_ttfb_ms >= 35 && s.overall.measured.median_ttfb_ms < 500); ok(`median TTFB ${s.overall.measured.median_ttfb_ms} ms: pass`);
const j = JSON.parse(readFileSync(join(dir, 'load.json'), 'utf8'));
assert.ok(j.runs.many && j.runs.light, 'both runs kept'); assert.equal(j.runs.many.requests, 100); assert.equal(j.runs.many.one_at_a_time, false);
const many = j.results.filter((r) => r.mode === 'many');
assert.equal(many.length, 3); assert.ok(j.results.some((r) => r.mode === 'light')); assert.match(many[0].item, /50 visitors at once/);
assert.match(many[0].target_suggested, /suggestion until the Tier 4 executive/); ok("load.json: the many rows written, the light rows kept, the target marked a suggestion");

// a slow page and a broken page fail
seen = 0;
const f = await L.runMany({ MANY_SITE: site, MANY_AT_ONCE: '10', MANY_ROUNDS: '1', MANY_PAGES: '/slow/,/broken/' });
const by = Object.fromEntries(f.pages.map((p) => [p.url, p]));
assert.equal(by['/slow/'].result, 'fail'); assert.ok(by['/slow/'].measured.median_ttfb_ms >= 500); ok('a page over 500 ms fails');
assert.equal(by['/broken/'].result, 'fail'); assert.equal(by['/broken/'].measured.errors, 5); ok('a page answering 500 fails with its errors counted');
assert.equal(f.overall.result, 'fail'); ok('the overall row fails');

srv.close();
console.log(`${n} passed`);
