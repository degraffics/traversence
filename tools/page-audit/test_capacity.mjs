// test_capacity.mjs — capacity-test.mjs against a local server: happy path, failures (500s, slow), recovery, window maths.
import http from 'node:http'; import assert from 'node:assert'; import { execFile } from 'node:child_process'; import { promisify } from 'node:util'; import { readFileSync, mkdtempSync } from 'node:fs'; import { tmpdir } from 'node:os'; import { join } from 'node:path';
import { run, verdict, inBusy, pct } from './capacity-test.mjs';
let mode = 'ok';
const srv = http.createServer((q, r) => { if (mode === 'err' && q.url === '/discovery.php') { r.statusCode = 500; return r.end('x'); } setTimeout(() => r.end('hi'), mode === 'slow' ? 700 : 5); }).listen(0);
await new Promise((r) => srv.on('listening', r)); const site = `http://127.0.0.1:${srv.address().port}`;
const base = { site, auth: '', visitors: 50, pages: ['/', '/discovery.php'], rounds: 2 };
let m = await run(base); assert.equal(m.requests, 200); assert.equal(m.errors, 0); assert(m.median_ttfb_ms < 500); assert.equal(verdict(m), 'pass');
mode = 'err'; m = await run(base); assert.equal(m.errors, 100); assert.equal(verdict(m), 'fail');
mode = 'slow'; m = await run(base); assert(m.median_ttfb_ms >= 500); assert.equal(verdict(m), 'fail');
mode = 'ok'; m = await run(base); assert.equal(verdict(m), 'pass');   // recovery
assert(inBusy(10, 9, 21, 3) && !inBusy(21, 9, 21, 3) && inBusy(23, 22, 6, 3) && inBusy(2, 22, 6, 3) && !inBusy(12, 22, 6, 3) && !inBusy(10, 9, 9, 3) && !inBusy(10, 9, 21, 0));
assert.equal(pct([1, 2, 3, 4], 50), 2); assert.equal(pct([], 50), null);
const out = join(mkdtempSync(join(tmpdir(), 'cap-')), 'c.json');
await promisify(execFile)('node', ['tools/page-audit/capacity-test.mjs'], { env: { ...process.env, CAPACITY_SITE: site, OUT: out, PAGES: '/', ROUNDS: '1' } });
const j = JSON.parse(readFileSync(out, 'utf8')); assert.equal(j.check, 'CAPACITY'); assert.equal(j.measured.visitors, 50); assert.equal(j.result, 'pass'); assert('run_in_busy_hours' in j.w0_busy_pacing);
srv.close(); console.log('capacity tests: all passed');
