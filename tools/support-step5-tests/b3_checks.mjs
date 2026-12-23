// #2263 B3: a Done-when item's selector checks, read in the browser (tools/page-audit/live-read-dw.mjs evalChecks through readDw), on a local
// page read with its query (?ticket=2): a list's count, a status line's opening words and words it must never hold (scoped to the selector,
// not anywhere on the page), controls disabled with a title, the ticket number in one element, and what can't be read (no such element, an
// empty status line, a bad selector) as not read (ok null), never a pass.
//   node tools/support-step5-tests/b3_checks.mjs
import { chromium } from 'playwright';
import http from 'node:http';
import { mkdtempSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { readDw, fileOf } from '../page-audit/live-read-dw.mjs';

let pass = 0, fail = 0;
const ok = (c, what) => { c ? pass++ : fail++; console.log(`${c ? '  ok ' : 'FAIL '} ${what}`); };
const page = (q) => `<html><body><main><h1>Direct upload</h1><p>Next: nothing here says Success outside the status line.</p>
  <div id="du-ticket">${q.includes('ticket=2') ? 'TRV-20261218-00002' : '<input>'}</div>
  <ul id="du-pre"><li>open</li><li>past planning</li><li>Done-when</li><li>reason</li><li>files held</li></ul>
  <p data-tv-status>Next: pick a reason.</p><p data-tv-status>Success: saved</p><p data-tv-status></p><span id="empty" data-x></span>
  <details><summary>Send</summary><button disabled title="Only Jason (the Founder)">Send package</button><button disabled title="Only Jason (the Founder)">Send files</button></details>
  <div id="mixed"><button disabled>A</button><button>B</button></div></main></body></html>`;
const srv = http.createServer((q, r) => { r.writeHead(200, { 'content-type': 'text/html' }); r.end(page(q.url)); });
await new Promise((res) => srv.listen(0, '127.0.0.1', res));
const SITE = `http://127.0.0.1:${srv.address().port}`;
const OUT = mkdtempSync(join(tmpdir(), 'b3-'));
const browser = await chromium.launch();
try {
  const p = await (await browser.newContext()).newPage();
  const checks = [
    { key: '1.1', sel: '#du-ticket', op: 'has', words: 'TRV-20261218-00002' },
    { key: '1.2', sel: '#du-pre', op: 'count', n: 5 },
    { key: '1.3', sel: '#du-pre', op: 'count', n: 4 },
    { key: '2.1', sel: '[data-tv-status]', op: 'begins', words: 'Next:', all: true },
    { key: '2.2', sel: '[data-tv-status]', op: 'lacks', words: 'Success', all: true },
    { key: '3.1', sel: 'details', op: 'disabled' },
    { key: '3.2', sel: 'details', op: 'title', words: 'Only Jason (the Founder)' },
    { key: '3.3', sel: '#mixed', op: 'disabled' },
    { key: '4.1', sel: '#nope', op: 'has', words: 'x' },
    { key: '4.2', sel: '#empty', op: 'begins', words: 'Next:' },
    { key: '4.3', sel: '#empty', op: 'disabled' },
    { key: '4.4', sel: '[[bad', op: 'exists' },
  ];
  for (const w of [1280, 390]) {
    const r = await readDw(p, { page: '/admin/config/directupload?ticket=2', who: 'executive', shows: [], checks }, w, SITE, OUT);
    const c = Object.fromEntries(r.checks.map((x) => [x.key, x]));
    ok(r.read && r.landed === '/admin/config/directupload?ticket=2', `${w}: the page is read with its query`);
    ok(existsSync(join(OUT, fileOf('/admin/config/directupload?ticket=2', w) + '.json')) && fileOf('/admin/config/directupload?ticket=2', w) !== fileOf('/admin/config/directupload', w), `${w}: its files are named by the query too`);
    ok(c['1.1'].ok === true, `${w}: #du-ticket shows the ticket number (the query's ticket)`);
    ok(c['1.2'].ok === true && c['1.3'].ok === false && /5 found, not 4/.test(c['1.3'].why), `${w}: #du-pre lists 5 items (and 4 is a fail, said)`);
    ok(c['2.1'].ok === false && /Success: saved/.test(c['2.1'].why), `${w}: every non-empty [data-tv-status] must begin "Next:": one doesn't, named`);
    ok(c['2.2'].ok === false, `${w}: "Success" in a status line is a fail; on the page elsewhere it isn't the check`);
    ok(c['3.1'].ok === true && c['3.1'].count === 2 && c['3.2'].ok === true, `${w}: both buttons disabled, each with the title (inside a folded drawer)`);
    ok(c['3.3'].ok === false && /"B" is enabled/.test(c['3.3'].why), `${w}: one enabled control fails "disabled", named`);
    ok(c['4.1'].ok === null && /no #nope on the page/.test(c['4.1'].why), `${w}: no such element: not read, never a pass`);
    ok(c['4.2'].ok === null && /empty/.test(c['4.2'].why) && c['4.3'].ok === null, `${w}: an empty status line, or no control: not read`);
    ok(c['4.4'].ok === null && /not a selector/.test(c['4.4'].why), `${w}: a selector the browser refuses: not read`);
  }
  const r = await readDw(p, { page: '/admin/config/directupload', who: 'executive', shows: [], checks: [{ key: '1.1', sel: '#du-ticket', op: 'has', words: 'TRV-20261218-00002' }] }, 1280, SITE, OUT);
  ok(r.checks[0].ok === false, 'the bare page (no ?ticket) is a different condition: its own result');
} finally { await browser.close(); srv.close(); }
console.log(`\n${fail ? `${fail} of ${pass + fail} FAILED` : `all ${pass} passed`}`);
process.exit(fail ? 1 : 0);
