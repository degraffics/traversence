// #280 (#408's look): a page new in the release (its admin section isn't in the live manifest, or "new_pages" names it) is
// compared as new: the before look was the fallback page (/admin/config/identity read as the Control Board), so no drop, data
// or drift rule reads it. Its standards, access and errors still block. Run: node tools/piece3-tests/new-section.test.mjs
import { compare } from '../page-audit/beforeafter.mjs';
let fails = 0, n = 0; const ok = (c, w) => { n++; console.log((c ? '  ok  ' : 'FAIL  ') + w); if (!c) fails++; };
const P = '/admin/config/identity';
const view = (o = {}, ba = {}) => ({ url: P, who: 'executive', advocate: 'Executive', size: 'phone', status: 200, scroll: false, edges: 0, names: 0, alt: 0, dialogs: [], ...o,
  ba: { lines: ['Control'], cards: 3, rows: 5, pins: 0, totals: [], primary: ['Save'], nav: 3, controls: [{ n: 'Save', h: '#', d: false }], regions: { main: { t: 'x' } }, canaries: [], ...ba } });
const shot = r => ({ results: [r], signins: { executive: 'ok' }, seconds: 1 });
const fall = view({}, { cards: 67, rows: 200, lines: ['Control Board', 'Work queue'], primary: ['Run check'] });   // the fallback
const mine = view({}, { cards: 2, rows: 0, lines: ['Company identity'], primary: ['Save it sealed'] });
const run = (after, exp) => compare(shot(fall), shot(fall), shot(after), { pages: [P], held: { hashes: [] }, ...exp }, '408');
let v = run(mine, {});
ok(v.verdict === 'block', 'without it: fewer cards and a changed page block (' + v.first + ')');
v = run(mine, { new_pages: [P] });
ok(v.verdict === 'pass' && v.blocks_total === 0, 'named as new: pass (' + v.verdict + ' ' + v.first + ')');
ok(v.notes.some(x => /new in this release/.test(x)), 'and said in its notes');
v = run(view({ scroll: true }, { cards: 2 }), { new_pages: ['https://traversence.com' + P] });
ok(v.verdict === 'block' && v.blocks.some(b => b.rule === 'layout'), 'a new page still has its standards checked: sideways scroll at 390 blocks');
v = run(view({ status: 403 }), { new_pages: [P] });
ok(v.verdict === 'block' && v.blocks.some(b => b.rule === 'access'), 'access still blocks on a new page');
const other = '/admin/config/control';
const f2 = { ...fall, url: other }; const a2 = { ...mine, url: other };
v = compare(shot(f2), shot(f2), shot(a2), { pages: [other], new_pages: [P], held: { hashes: [] } }, '408');
ok(v.verdict === 'block', 'another page not named new is still compared as ever');
console.log(`${n - fails}/${n}`); process.exit(fails ? 1 : 0);
