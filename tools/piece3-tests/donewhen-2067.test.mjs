// #2067 (0183 §2 Implement; its 2026-12-12 note, item 10): the ticket's own Done when reaches the release check on staging and
// its staging-checkable items pass BEFORE publish. Reproduces the four releases that went live with an empty "done_when" and
// failed their verify (#6/#665, #14/#666, #3/#667, #43/#668): each is now caught on staging (a block, rule "done", the miss
// in done_misses for the re-take's brief) or refused at send.py, from the tickets' real Done-when words.
// Run: node tools/piece3-tests/donewhen-2067.test.mjs   (needs php and Playwright's Chromium; see this folder's README)
import http from 'node:http';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import os from 'node:os';
import { chromium } from 'playwright';
import { pageCheck } from '../page-audit/page-check.mjs';
import { compare, doneChecks } from '../page-audit/beforeafter.mjs';
import path from 'node:path'; import { fileURLToPath } from 'node:url';
const here = path.dirname(fileURLToPath(import.meta.url)); const PA = path.join(here, '../page-audit');

// the tickets' Done when, as the queue holds them (releases/queue-moves.json; #6's and #14's from their verify records)
const DW = {
  3: "on live /admin/config/control, an acknowledged trip (including a whole-workflow trip) shows 'Seen by <name>, <time>' as its state line with an Undo button; Undo reopens it unacknowledged ('Undone: it's open and unacknowledged again.'); an unacknowledged alarm shows Acknowledge and no Undo",
  43: "Service register's Gemini card says Paid tier (no 'free tier' wording) and names the prepaid balance as its cap (Thresholds gemini_balance_usd, $20 as funded by Jason's Cloud Prepay top-up; R36 covers it as a top-up first, and the setting's note says Tier 4 confirms); Operations usage and the Ledger show Gemini's counted spend in dollars against that balance; Gemini calls stop (work waits, no Claude fallback) when the month's counted spend reaches the balance; staging hold and 0164 §0.8 public-only routing unchanged",
  14: 'Live, and Order #12 reads right.',
  6: 'On live, Modules > Ledger lists one row per paid account with its cap, spend, bills and source; paid-ledger-test passes',
};
// the admin sections by label, as donewhen.sections() reads them from the mirror's manifests.php
const SECS = { 'service register': '/admin/config/register', 'modules': '/admin/config/register', 'ledger': '/admin/config/ledger' };
const py = (code) => JSON.parse(execFileSync('python3', ['-c', `import sys,json;sys.path.insert(0,${JSON.stringify(PA)});import donewhen as d\n${code}`]).toString());
const checks = (n, rel = {}, known = null) => py(`p,t,l=d.checks_for(${JSON.stringify(DW[n])},${JSON.stringify(rel)},${JSON.stringify(SECS)}${known ? ',' + JSON.stringify(known) : ''});print(json.dumps({'pages':p,'tests':t,'live':l}))`);

let V = {}; const PAGES = {
  '/admin/config/control': v => v.ack ? '<div class="alarm"><p data-tv-status>Seen by Ops Staff, 09:12 MST</p><button>Undo</button></div>' : '<div class="alarm"><p data-tv-status>Tripped 09:10</p><button>Acknowledge</button></div>',
  '/admin/config/register': v => `<article class="card"><h3>Gemini</h3><p>${v.paid ? 'Paid tier · cap $20 prepaid balance' : 'Free tier · 0 cost'}</p></article>`,
};
const srv = http.createServer((q, r) => { const u = new URL(q.url, 'http://x').pathname; r.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  r.end(`<!doctype html><meta name=viewport content="width=device-width,initial-scale=1"><style>body{background:#E4DCC5;color:#2A1D14}button{background:#8C3A23;color:#fff;border:0}</style><main><h1>Admin</h1>${(PAGES[u] || (() => ''))(V)}</main>`); });
await new Promise(ok => srv.listen(0, '127.0.0.1', ok)); const SITE = 'http://127.0.0.1:' + srv.address().port;
const browser = await chromium.launch(); const ctx = await browser.newContext();
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 500) : '')); } };
const look = async (page, v, dw) => { V = v; const out = []; for (const size of ['desktop', 'phone']) {
  const f = await pageCheck(ctx, 'executive', page, size, { site: SITE, extra: async p => ({ done: await doneChecks(p, dw, page, size, 'executive') }) });
  f.advocate = 'advocate-executive'; f.ba = { lines: [], controls: [], regions: {} }; if (!f.done.length) delete f.done; out.push(f); } return { signins: { executive: 'ok' }, results: out, seconds: 1 }; };
const judge = async (page, before, after, exp) => { const b = await look(page, before, exp.done_when); const a = await look(page, after, exp.done_when); return compare(b, b, a, { pages: [page], ...exp }, '1'); };

try {
  // ---- #3 / release #667: "Seen by <name>, <time>" not rendered
  const c3 = checks(3);
  t('#3: the Done when reads into a staging check: /admin/config/control shows "Seen by" (the placeholder cut)', c3.pages.some(c => c.page === '/admin/config/control' && c.shows === 'Seen by'), c3);
  t('#3: Undo\'s result (an action) stays for the verify on live, never a staging check', c3.live.some(w => /^Undo reopens/.test(w)) && !c3.pages.some(c => /Undone/.test(c.shows)), c3);
  const r3 = await judge('/admin/config/control', { ack: false }, { ack: false }, { done_when: c3.pages, done_live: c3.live });
  t('#3: the after look without the state line blocks before publish (rule "done"), the miss named for the re-take', r3.verdict === 'block' && r3.blocks.some(x => x.rule === 'done') && r3.done_misses.length > 0 && /Seen by/.test(r3.done_misses[0]), { v: r3.verdict, m: r3.done_misses });
  t('#3: the verdict lists done_when, staging and live items both', r3.done_when.some(x => x.where === 'staging' && x.ok === false) && r3.done_when.some(x => x.where === 'live' && x.ok === null), r3.done_when);
  const r3b = await judge('/admin/config/control', { ack: false }, { ack: true }, { done_when: c3.pages, done_live: c3.live });
  t('#3: with the state line drawn, the Done-when check passes', r3b.done_when.filter(x => x.where === 'staging').every(x => x.ok === true) && !r3b.blocks.some(x => x.rule === 'done'), { v: r3b.verdict, dw: r3b.done_when, first: r3b.first });

  // ---- #43 / release #668: Service register doesn't show the paid tier
  const c43 = checks(43);
  t('#43: "Service register" is found by its admin label: /admin/config/register shows "Paid tier"', c43.pages.length === 1 && c43.pages[0].page === '/admin/config/register' && c43.pages[0].shows === 'Paid tier', c43);
  t('#43: words in brackets ("the setting\'s note says Tier 4") and "no \'free tier\'" make no check', !c43.pages.some(c => /^Tier|free tier/i.test(c.shows)), c43.pages);
  const r43 = await judge('/admin/config/register', { paid: false }, { paid: false }, { done_when: c43.pages, done_live: c43.live });
  t('#43: still "Free tier" after: blocked on staging, never published', r43.verdict === 'block' && /Paid tier/.test(r43.done_misses.join(' ')), { v: r43.verdict, m: r43.done_misses });
  const r43b = await judge('/admin/config/register', { paid: false }, { paid: true }, { done_when: c43.pages, done_live: c43.live });
  t('#43: "Paid tier" drawn: its Done-when check passes', !r43b.blocks.some(x => x.rule === 'done'), r43b.blocks);

  // ---- #6 / release #665: paid-ledger-test fails 5 of 6
  const c6 = checks(6);
  t('#6: "paid-ledger-test passes" names the repo\'s test: tools/control-board-tests/paid-ledger-test.php', c6.tests.length === 1 && c6.tests[0].test === 'tools/control-board-tests/paid-ledger-test.php', c6);
  const tmp = mkdtempSync(path.join(os.tmpdir(), 'dw2067-')); mkdirSync(path.join(tmp, 'tools/x-tests'), { recursive: true }); mkdirSync(path.join(tmp, 'mirror/sync-app/lib'), { recursive: true });
  writeFileSync(path.join(tmp, 'tools/x-tests/ledger-test.php'), '<?php $ok = is_file($argv[1] . "/lib/PaidLedger.php") && str_contains(file_get_contents($argv[1] . "/lib/PaidLedger.php"), "PAID_OK"); echo $ok ? "6 passed\\n" : "1 passed, 5 failed\\n"; exit($ok ? 0 : 1);');
  writeFileSync(path.join(tmp, 'mirror/sync-app/lib/PaidLedger.php'), '<?php // live: keys paidco/plainco not in PAID');
  const run = (zipBody) => py(`import zipfile,os\nz=${JSON.stringify(path.join(tmp, 'r.zip'))}\nwith zipfile.ZipFile(z,'w') as f:\n  f.writestr('release.json','{}')\n  ${zipBody ? `f.writestr('app/lib/PaidLedger.php', ${JSON.stringify(zipBody)})` : 'pass'}\nprint(json.dumps(d.run_tests([{'test':'tools/x-tests/ledger-test.php','what':'paid-ledger-test passes'}], ${JSON.stringify(path.join(tmp, 'mirror'))}, z, ${JSON.stringify(tmp)})))`);
  const bad = run(''); const good = run('<?php // PAID_OK');
  t('#6: the named test runs against the mirror with the zip laid over it: fails on the live code, says how', bad[0].ok === false && /5 failed/.test(bad[0].why), bad);
  t('#6: the zip\'s fixed file makes it pass', good[0].ok === true, good);
  const b6 = await look('/admin/config/register', { paid: true }, []);
  const r6 = compare(b6, b6, b6, { pages: ['/admin/config/register'], done_when: [], done_tests: c6.tests.map(x => ({ ...x, test: 'tools/x-tests/ledger-test.php' })), test_results: bad }, '665');
  t('#6: a failed Done-when test blocks the release on staging (rule "done"), its failure in done_misses', r6.verdict === 'block' && r6.blocks.some(x => x.rule === 'done' && x.page === 'tools/x-tests/ledger-test.php') && /5 failed/.test(r6.done_misses.join(' ')), { v: r6.verdict, first: r6.first, m: r6.done_misses });
  const r6b = compare(b6, b6, b6, { pages: ['/admin/config/register'], done_when: [], done_tests: [{ test: 'tools/x-tests/ledger-test.php', what: 'paid-ledger-test passes' }] }, '665');
  t('#6: a named test that didn\'t run leaves the look incomplete (a person looks), never a pass', r6b.verdict === 'incomplete' && r6b.done_when.some(x => x.test && x.ok === null), { v: r6b.verdict, dw: r6b.done_when });
  // ---- #2067 r2i / release #679: one-dialog.cjs needs playwright (and a harness URL); the check has neither: unrun, never a block
  writeFileSync(path.join(tmp, 'tools/x-tests/one-dialog.cjs'), "const { chromium } = require('playwright-not-here-2067'); process.exit(0);");
  const unrun = py(`print(json.dumps(d.run_tests([{'test':'tools/x-tests/one-dialog.cjs','what':'one-dialog.cjs passes'}], ${JSON.stringify(path.join(tmp, 'mirror'))}, '', ${JSON.stringify(tmp)})))`);
  t('#679: a test the check lacks a module for is unrun (ok null), says which module', unrun[0].ok === null && /playwright-not-here-2067 is not installed/.test(unrun[0].why), unrun);
  const r679 = compare(b6, b6, b6, { pages: ['/admin/config/register'], done_when: [], done_tests: [{ test: 'tools/x-tests/one-dialog.cjs', what: 'one-dialog.cjs passes' }], test_results: unrun }, '679');
  t('#679: an unrun test never blocks (no withdrawal): the look is incomplete, a person looks, its why in the note', r679.verdict === 'incomplete' && !r679.blocks.some(x => x.rule === 'done') && r679.done_when.some(x => x.test && x.ok === null), { v: r679.verdict, b: r679.blocks, dw: r679.done_when });

  const real = path.join(here, '../../../traverse-3way-sync');
  if (existsSync(path.join(real, 'sync-app/lib/PaidLedger.php'))) {
    const live = py(`print(json.dumps(d.run_tests([{'test':'tools/control-board-tests/paid-ledger-test.php','what':'w'}], ${JSON.stringify(real)}, '')))`);
    t('#6 for real: paid-ledger-test against the live mirror fails, as release #665\'s verify found', live[0].ok === false, live);
  }

  // ---- #14 / release #666: "Order #12 reads right" names nothing a check can see
  const c14 = checks(14);
  t('#14: nothing in its Done when is checkable on staging (no page, words or test): all left for live', c14.pages.length === 0 && c14.tests.length === 0 && c14.live.length === 1, c14);
  const p14 = py(`print(json.dumps([d.problems(${JSON.stringify(DW[14])}, {}, True, ${JSON.stringify(SECS)}), d.problems(${JSON.stringify(DW[14])}, {'done_when':[{'page':'/admin/backoffice/orders/12','shows':'Two legs','what':'Order #12 reads right'}]}, True, {}), d.problems(${JSON.stringify(DW[14])}, {'done_when_live':'order #12 exists only on live'}, True, {}), d.problems(${JSON.stringify(DW[14])}, {}, False, {}), d.problems(${JSON.stringify(DW[3])}, {}, True, ${JSON.stringify(SECS)})]))`);
  t('#14: send.py refuses a page-drawing release for it, saying to name checks or why only live shows it', /names nothing the release check can see on staging/.test(p14[0]) && /done_when_live/.test(p14[0]), p14[0]);
  t('#14: fine once release.json names its check, or says why only live shows it; a backend-only release isn\'t asked', p14[1] === '' && p14[2] === '' && p14[3] === '', p14);
  t('#3: a Done when with a staging-checkable item needs nothing more at send', p14[4] === '', p14[4]);
  const lv = checks(3, { done_when_live: 'acknowledged trips exist only on live' });
  t('"done_when_live" drops the parsed page checks (said why), and they stay for the verify', lv.pages.length === 0 && lv.live.length >= 3, lv);

  // ---- reach.py: release.json may name a test; malformed ones are still refused
  const rp = JSON.parse(execFileSync('python3', ['-c', `import sys,json;sys.path.insert(0,${JSON.stringify(PA)});import reach
print(json.dumps([reach.done_when_problems({'done_when':[{'test':'tools/control-board-tests/paid-ledger-test.php','what':'w'}]}), bool(reach.done_when_problems({'done_when':[{'test':'../x.php','what':'w'}]})), bool(reach.done_when_problems({'done_when':[{'test':'tools/a-tests/b.php'}]}))]))`]).toString());
  t('reach.py: a {"test", "what"} check is accepted; a path outside tools/*-tests/ or no "what" is refused', rp[0] === '' && rp[1] && rp[2], rp);
} catch (e) { fail++; console.log('FAIL  ' + String(e.stack || e).split('\n').slice(0, 4).join(' ')); }
await browser.close(); srv.close();
console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
