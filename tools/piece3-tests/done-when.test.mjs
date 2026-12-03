// The ticket's Done-when checks in the look (queue move 25, part c): release.json's "done_when" (reach.py) read on the same
// page loads as the before-and-after check (beforeafter.mjs doneChecks), judged by compare(): every view that reads a check
// must hold it; a check no view read leaves the look incomplete. Run: node tools/piece3-tests/done-when.test.mjs
import http from 'node:http';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';
import { pageCheck } from '../page-audit/page-check.mjs';
import { compare, doneChecks, doneFor } from '../page-audit/beforeafter.mjs';
import path from 'node:path'; import { fileURLToPath } from 'node:url';
const here = path.dirname(fileURLToPath(import.meta.url));
let V = 'base';
const srv = http.createServer((q, r) => { r.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  r.end(`<!doctype html><meta name=viewport content="width=device-width,initial-scale=1"><style>body{background:#E4DCC5;color:#2A1D14}button{background:#8C3A23;color:#fff;border:0}</style><main><h1>Plans</h1>${V === 'done' ? '<p>Your plan renews on the 1st.</p><button class="renew">Renew</button>' : '<p>Old words here.</p>'}</main>`); });
await new Promise(ok => srv.listen(0, '127.0.0.1', ok)); const SITE = 'http://127.0.0.1:' + srv.address().port;
const browser = await chromium.launch(); const ctx = await browser.newContext();
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 400) : '')); } };
const DW = [{ page: '/plans.php', shows: 'renews on the 1st', what: 'The plan page says when it renews', size: 'both', who: '' },
  { page: '/plans.php', selector: 'button.renew', what: 'A Renew button', size: 'phone', who: 'guest' },
  { page: '/plans.php', absent: 'Old words', what: 'The old words are gone', size: 'desktop', who: '' }];
const look = async (v, size, checks = DW) => { V = v; const f = await pageCheck(ctx, 'guest', '/plans.php', size, { site: SITE, extra: async p => ({ done: await doneChecks(p, checks, '/plans.php', size, 'guest') }) });
  f.advocate = 'advocate-guest'; f.ba = { lines: [], controls: [], regions: {} }; if (!f.done.length) delete f.done; return f; };
try {
  t('doneFor: a check for the phone isn\'t read at 1280; one for another account isn\'t read as the guest', doneFor(DW, '/plans.php', 'desktop', 'guest').length === 2 && doneFor([{ ...DW[0], who: 'owner' }], '/plans.php', 'phone', 'guest').length === 0);
  const before = { signins: { guest: 'ok' }, results: [await look('base', 'desktop'), await look('base', 'phone')], seconds: 1 };
  const good = { signins: { guest: 'ok' }, results: [await look('done', 'desktop'), await look('done', 'phone')], seconds: 1 };
  const bad = { signins: { guest: 'ok' }, results: [await look('base', 'desktop'), await look('base', 'phone')], seconds: 1 };
  const r1 = compare(before, before, good, { pages: ['/plans.php'], done_when: DW }, '1');
  t('every Done-when check holds after: pass, each one ok in the verdict', r1.verdict === 'pass' && r1.done_when.every(x => x.ok === true), { v: r1.verdict, first: r1.first, dw: r1.done_when, notes: r1.notes });
  const r2 = compare(before, before, bad, { pages: ['/plans.php'], done_when: DW }, '2');
  t('the release doesn\'t do what was asked: block, rule "done", naming the Done-when line', r2.verdict === 'block' && r2.blocks.some(x => x.rule === 'done' && /says when it renews/.test(x.what)), { v: r2.verdict, first: r2.first });
  t('… and the verdict says which checks failed', r2.done_when.filter(x => x.ok === false).length === 3, r2.done_when);
  const r3 = compare(before, before, bad, { pages: ['/other'], done_when: DW }, '3');
  t('a Done-when check failing on a page reach didn\'t name: still a block, never the audit', r3.verdict === 'block' && r3.blocks.some(x => x.rule === 'done'), { v: r3.verdict });
  const far = [{ page: '/never.php', shows: 'x', what: 'A page nobody opened', size: 'both', who: '' }];
  const goodFar = { signins: { guest: 'ok' }, results: [await look('done', 'desktop', far), await look('done', 'phone', far)], seconds: 1 };
  const r4 = compare(before, before, goodFar, { pages: ['/plans.php'], done_when: far }, '4');
  t('a check no view read: incomplete (a person looks), never a pass', r4.verdict === 'incomplete' && /Done-when checks not read/.test(r4.notes[0]) && r4.done_when[0].ok === null, { v: r4.verdict, notes: r4.notes.slice(0, 2) });
  const goodNone = { signins: { guest: 'ok' }, results: [await look('done', 'desktop', []), await look('done', 'phone', [])], seconds: 1 };
  const r5 = compare(before, before, goodNone, { pages: ['/plans.php'] }, '5');
  t('no Done-when checks: the look is "nothing got worse" as before', r5.verdict === 'pass' && r5.done_when.length === 0);
  const py = execFileSync('python3', ['-c', `import sys,json;sys.path.insert(0,${JSON.stringify(path.join(here, '../page-audit'))});import reach
ok={'done_when':[{'page':'/plans.php','shows':'x','what':'w'},{'page':'/a','selector':'b','size':'phone','who':'owner','what':'w2'}]}
bad1={'done_when':[{'page':'plans','shows':'x','what':'w'}]}; bad2={'done_when':[{'page':'/a','shows':'x','absent':'y','what':'w'}]}; bad3={'done_when':[{'page':'/a','shows':'x'}]}; bad4={'done_when':[{'page':'/a','shows':'x','who':'root','what':'w'}]}
print(json.dumps([reach.done_when_problems(ok), len(reach.done_when_checks(ok)), bool(reach.done_when_problems(bad1)), bool(reach.done_when_problems(bad2)), bool(reach.done_when_problems(bad3)), bool(reach.done_when_problems(bad4)), reach.done_when_problems({}), bool(reach.done_when_problems({'done_when': []}))]))`]).toString();
  const [okWhy, n, b1, b2, b3, b4, none, empty] = JSON.parse(py);
  t('reach.py: well-formed checks pass, kept as they are', okWhy === '' && n === 2, py);
  t('reach.py: refused: a page that isn\'t a path, two kinds in one check, no "what", an unknown account', b1 && b2 && b3 && b4, py);
  t('reach.py: no "done_when" at all is fine (send.py notes it); an empty list is refused', none === '' && empty, py);
} catch (e) { fail++; console.log('FAIL  ' + String(e.stack || e).split('\n').slice(0, 3).join(' ')); }
await browser.close(); srv.close();
console.log('\n' + pass + ' passed, ' + fail + ' failed'); process.exit(fail ? 1 : 0);
