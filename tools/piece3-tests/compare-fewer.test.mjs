// A release can name an intended drop in rows on its own pages (Work queue move 185; the CEO's Tier 3 review, 2026-12-03).
// #405 (#201) blocked on "Fewer rows: 241 before, 216 after" at /admin/config/control: the empty-brief and Audit tickets had
// moved to the closed Backlog on purpose, and the check had no way to be told. Now release.json's also_changes can carry
// {page, why, fewer: 'rows'|'cards'|'pins' (or a list), at_least: n}: that drop on that page is a note, "named by the release",
// kept in the verdict's "named" for the release's record and the digest. It still blocks below the floor, at 0, with no floor,
// with no reason, for a kind or a page not named, and for a release without the key. The page matches however it's written
// (a full address on our sites, a trailing slash, /index.php, an anchor); a full address on another site names nothing.
// Run: node tools/piece3-tests/compare-fewer.test.mjs
import { compare, pageKey, samePage, fewerNamed } from '../page-audit/beforeafter.mjs';
let fails = 0, n = 0; const ok = (c, w) => { n++; console.log((c ? '  ok  ' : 'FAIL  ') + w); if (!c) fails++; };
const P = '/admin/config/control';
const view = (url, rows, extra = {}) => ({ url, who: 'executive', advocate: 'Executive', size: 'desktop', status: 200, scroll: false, edges: 0, names: 0, alt: 0, dialogs: [],
  ba: { lines: ['Control', 'Work queue'], cards: 3, rows, pins: 0, totals: [], primary: ['Save'], nav: 3, controls: [{ n: 'Save', h: '#', d: false }], regions: { main: { t: 'x' } }, canaries: [] }, ...extra });
const shot = results => ({ results, signins: { executive: 'ok' }, seconds: 10 });
const held = { hashes: [] };
const run = (after, also, pages = [P], before = 241) => compare(shot([view(P, before)]), shot([view(P, before)]), shot([view(P, after)]), { pages, also_changes: also, held }, '405');
const named = (extra = {}) => [{ page: P, why: 'Needs Founder: empty-brief and Audit tickets move to the closed Backlog (#201)', fewer: 'rows', at_least: 200, ...extra }];

// 1. the drop #405 made, named with its floor: a note, not a block, and in "named" for the record and the digest
let v = run(216, named());
ok(v.verdict === 'pass' && v.blocks_total === 0, 'named, above its floor (241 → 216, at least 200): pass (' + v.verdict + (v.first ? ': ' + v.first : '') + ')');
ok(v.named.length === 1 && v.named[0].kind === 'rows' && v.named[0].before === 241 && v.named[0].after === 216 && v.named[0].at_least === 200 && v.named[0].page === P, 'and it\'s in the verdict\'s "named": ' + JSON.stringify(v.named[0] || {}));
ok(v.notes.some(x => x.includes('named by the release') && x.includes('241 before, 216 after')), 'and said in its notes');
ok(run(200, named()).verdict === 'pass', 'exactly at the floor: pass');

// 2. the floor: below it, or none left, it still blocks (the CEO's point 1)
v = run(150, named());
ok(v.verdict === 'block' && v.blocks.some(b => b.rule === 'data' && b.what.includes('below its floor of 200')), 'below the floor: blocks (' + v.first + ')');
v = run(0, named({ at_least: 1 }));
ok(v.verdict === 'block' && v.blocks.some(b => b.what.includes('none are left')), 'none left, even with a floor of 1: blocks (' + v.first + ')');
v = run(216, named({ at_least: undefined }));
ok(v.verdict === 'block' && v.blocks.some(b => b.what.includes('no "at_least" floor')), 'named with no floor: blocks (' + v.first + ')');
ok(run(216, named({ at_least: 0 })).verdict === 'block' && run(216, named({ at_least: 'lots' })).verdict === 'block' && run(216, named({ at_least: 2.5 })).verdict === 'block', 'a floor of 0, words or a fraction: blocks');
ok(run(216, named({ at_least: '200' })).verdict === 'pass', 'a floor written as "200": read as 200');
ok(run(216, named({ why: '  ' })).verdict === 'block', 'named with no reason: blocks');

// 3. everything not named stays strict
ok(run(216, undefined).verdict === 'block', 'a release without also_changes: still blocks');
ok(run(216, [{ page: P, why: 'its new line' }]).verdict === 'block', 'also_changes for the page with no "fewer": still blocks');
v = compare(shot([view(P, 241)]), shot([view(P, 241)]), shot([view(P, 216, { ba: { ...view(P, 216).ba, cards: 1 } })]), { pages: [P], also_changes: named(), held }, '405');
ok(v.verdict === 'block' && v.blocks.some(b => b.what.startsWith('Fewer cards')) && !v.blocks.some(b => b.what.startsWith('Fewer rows')), 'rows named, cards not: the fewer cards still block, the rows don\'t');
ok(run(216, named({ fewer: ['cards', 'rows'] })).verdict === 'pass', '"fewer" as a list naming rows: pass');
v = compare(shot([view(P, 241), view('/admin/other', 50)]), shot([view(P, 241), view('/admin/other', 50)]), shot([view(P, 216), view('/admin/other', 40)]), { pages: [P, '/admin/other'], also_changes: named(), held }, '405');
ok(v.verdict === 'block' && v.blocks.some(b => b.page === '/admin/other' && b.what.startsWith('Fewer rows')) && !v.blocks.some(b => b.page === P), 'another page the release reaches, not named: still blocks there');

// 4. the page however it's written (the CEO's point 2)
for (const u of ['https://traversence.com/admin/config/control', 'https://staging.trvgo.us/admin/config/control/', 'https://www.traversence.com/admin/config/control#cb-wq', '/admin/config/control/', ' /admin/config/control '])
  ok(run(216, named({ page: u })).verdict === 'pass', 'named as ' + JSON.stringify(u) + ': it matches');
for (const u of ['https://example.com/admin/config/control', 'admin/config/control', '/admin/config', '/admin/config/control?tab=2', 'javascript:/admin/config/control', '//example.com/admin/config/control', ''])
  ok(run(216, named({ page: u })).verdict === 'block', 'named as ' + JSON.stringify(u) + ': names something else, it blocks');
ok(pageKey('/x/index.php') === '/x' && pageKey('/') === '/' && pageKey('/index.php') === '/' && pageKey('/a%20b?q=1#z') === '/a b?q=1', 'pageKey: /index.php, the root, %-escapes, the query kept and the anchor dropped');
ok(samePage('https://traversence.com/shop.php?x=1', '/shop.php?x=1') && !samePage('/shop.php?x=1', '/shop.php?x=2'), 'samePage: a query must match');
ok(fewerNamed(null, P, 'rows', 216) === null && fewerNamed('x', P, 'rows', 216) === null, 'fewerNamed: no list names nothing');

// 5. the partial path (a before look that timed out, on a page the release doesn't name in its pages): the same rule
const slow = view(P, 241, { error: 'Timeout 45000ms exceeded' });
v = compare(shot([slow]), shot([slow]), shot([view(P, 216)]), { pages: [], also_changes: named(), held }, '405');
ok(!v.blocks.some(b => b.what.startsWith('Fewer rows')) && v.named.length === 1, 'partial look, named above its floor: a note (' + v.verdict + ')');
v = compare(shot([slow]), shot([slow]), shot([view(P, 216)]), { pages: [], held }, '405');
ok(v.audit.some(b => b.what.startsWith('Fewer rows')), 'partial look, not named: found as ever (to the audit, off the release\'s pages)');

console.log(`\n${n - fails} of ${n} checks pass`); process.exit(fails ? 1 : 0);
