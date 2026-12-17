// #58 (2026-12-17): release #721 (report-2090-10, #2090) was withdrawn on "Fewer rows: 233 before, 209 after (executive,
// /admin/config/control, phone)" (run https://github.com/degraffics/traversence/actions/runs/50149016455). Its change was
// Report.php's text; the rows were the board's Work-queue tables, which on staging follow live's queue, and the PM closed
// tickets between the before looks (20:17) and the after look (20:28). The two before looks a minute apart agreed, so the
// drop read as the release's. Now a view that drops is looked at on live too (the witness: the same account and width, the
// code without the release, the records staging follows), and liveDrift reads it table by table: live holding fewer than
// staging did, and staging after holding at least what live holds, is live's records moving (a note); a release that loses
// records holds fewer than live and still blocks, as does a drop with no witness, a witness that failed or a table live
// draws differently. Fails on the old code (case 1 blocks there).
// Run: node tools/piece3-tests/compare-drift-58.test.mjs
const M = await import('../page-audit/beforeafter.mjs');
const { compare } = M;
let fails = 0, n = 0; const ok = (c, w) => { n++; console.log((c ? '  ok  ' : 'FAIL  ') + w); if (!c) fails++; };
const P = '/admin/config/control';
const T = { pl: 'Work queue · Planning|# Ticket Goal Stage', bu: 'Work queue · Building|# Ticket Goal Stage', co: 'Work queue · Confirmation|# Ticket Goal Stage', ho: 'Work queue · On hold|# Ticket Goal Stage' };
const tabs = (pl, bu, co, ho) => ({ [T.pl]: pl, [T.bu]: bu, [T.co]: co, [T.ho]: ho });
const sum = t => Object.values(t).reduce((a, x) => a + x, 0);
const view = (tables, extra = {}, ba = {}) => ({ url: P, who: 'executive', advocate: 'advocate-staff-views', size: 'phone', status: 200, scroll: false, edges: 0, names: 0, alt: 0, dialogs: [], console: [], requests: [],
  ba: { lines: ['Control', 'Work queue'], cards: 12, rows: sum(tables), tables, pins: 0, totals: [], primary: [], nav: 3, controls: [{ n: 'Report', h: '#', d: false }], regions: { main: { t: 'x' } }, canaries: [], ...ba }, ...extra });
const witness = (tables, extra = {}) => ({ witness: { site: 'https://traversence.com', at: '2026-12-17T20:28:40Z', status: 200, landed_signin: false, rows: sum(tables), cards: 12, pins: 0, tables, ...extra } });
const shot = results => ({ results, signins: { executive: 'ok' }, seconds: 10 });
const exp = { pages: [P], held: { hashes: [] }, files: ['app/lib/Report.php'] };
const before = tabs(89, 96, 8, 40);                  // 233, as #721's before looks read it (both alike)
const run = (after, ex = {}, b2 = before) => compare(shot([view(before)]), shot([view(b2)]), shot([view(after, ex)]), exp, '721');

// 1. #721's case: the Confirmation table closed 24 tickets on live between the looks; live shows 209 now, as staging after does
let v = run(tabs(89, 96, 8 - 8, 40 - 16), witness(tabs(89, 96, 0, 24)));
ok(v.verdict === 'pass' && v.blocks_total === 0, "#721's case (233 → 209, live holds 209 now): pass, not withdrawn (" + v.verdict + (v.first ? ': ' + v.first : '') + ')');
ok(v.notes.some(x => x.includes("live's records moved") && x.includes('233 before, 209 after')), 'and said in its notes as live\'s records moving');
// 2. live moved further on by the witness's minute: staging after holds more than live, nothing of the release's lost
ok(run(tabs(89, 96, 0, 24), witness(tabs(89, 94, 0, 22))).verdict === 'pass', 'live closed more by the witness (207): pass');

// 3. a real drop the release causes is still caught
v = run(tabs(89, 96, 0, 24), witness(before));
ok(v.verdict === 'block' && v.blocks.some(b => b.rule === 'data' && b.what === 'Fewer rows: 233 before, 209 after'), 'live unchanged (233) and staging after 209: the release lost them: blocks (' + v.first + ')');
v = run(tabs(89, 72, 8, 40), witness(tabs(89, 96, 8, 36)));
ok(v.verdict === 'block', 'live dropped 4 in one table, staging lost 24 in another: blocks (' + v.first + ')');
ok(run(tabs(89, 96, 8, 20), witness(tabs(89, 96, 8, 30))).verdict === 'block', 'live dropped (40 → 30) but staging after holds fewer than live (20): blocks');
ok(run(tabs(0, 0, 0, 0), witness(tabs(89, 96, 0, 24))).verdict === 'block', 'the release empties the tables while live holds 209: blocks');
ok(run(tabs(89, 96, 0, 24), witness(tabs(89, 96, 0, 25))).verdict === 'block', 'live gained one by the witness (210 > 209): blocks, never guessed');

// 4. no witness, or one that can't be read, blocks as before
ok(run(tabs(89, 96, 0, 24)).verdict === 'block', 'no live witness (a look from before #58, or none taken): blocks');
ok(run(tabs(89, 96, 0, 24), witness(tabs(89, 96, 0, 24), { error: 'Timeout 45000ms' })).verdict === 'block', 'a witness that timed out: blocks');
ok(run(tabs(89, 96, 0, 24), witness(tabs(89, 96, 0, 24), { landed_signin: true })).verdict === 'block', 'a witness sent to the sign-in page: blocks');
ok(run(tabs(89, 96, 0, 24), witness(tabs(89, 96, 0, 24), { status: 500 })).verdict === 'block', 'a witness that answered 500: blocks');
const other = { 'Work queue · Planning|# Ticket Goal Stage': 89, 'Work queue · Building|# Ticket Goal Stage': 96, 'Held|What Where': 24 };
ok(run(tabs(89, 96, 0, 24), witness(other)).verdict === 'block', 'live doesn\'t draw the dropped table the same way (its heads differ): blocks');
ok(run(tabs(89, 96, 0, 24), { witness: { status: 200, rows: 209, cards: 12 } }).verdict === 'block', 'a witness with no tables: blocks');

// 5. cards and pins: the page's count against live's
const cv = (cards, w) => compare(shot([view(before)]), shot([view(before)]), shot([view(before, w === undefined ? {} : witness(before, { cards: w }), { cards })]), exp, '721');
ok(cv(9, 9).verdict === 'pass', 'fewer cards (12 → 9), live holds 9: pass');
ok(cv(9, 12).verdict === 'block', 'fewer cards (12 → 9), live holds 12: blocks');
ok(cv(9).verdict === 'block', 'fewer cards with no witness: blocks');

// 6. the two before looks that already disagree stay as they were (moving: no block, no witness needed)
ok(run(tabs(89, 96, 0, 24), {}, tabs(89, 96, 0, 24)).verdict === 'pass', 'before looks that differ already (233, then 209): drift as before');

// 7. which views get a witness, and the look's tables from a real page (Chromium)
ok(typeof M.dropsOf === 'function' && M.dropsOf(view(before), view(before), view(tabs(89, 96, 0, 24))).join() === 'rows' && M.dropsOf(view(before), view(before), view(before)).length === 0, 'dropsOf names a view with fewer rows, and none without');
try {
  const { chromium } = await import('playwright'); const br = await chromium.launch(); const p = await br.newPage();
  await p.setContent('<main><section><h2>Work queue · Planning 3</h2><table><thead><tr><th>#</th><th>Ticket</th></tr></thead><tbody><tr><td>1</td></tr><tr><td>2</td></tr><tr><td>3</td></tr></tbody></table></section>'
    + '<section><h2>Work queue · Building 1</h2><table><thead><tr><th>#</th><th>Ticket</th></tr></thead><tbody><tr><td>4</td></tr></tbody></table></section></main>');
  const r = (await M.extra(p, 'desktop')).ba; await br.close();
  const keys = Object.keys(r.tables || {});
  ok(r.rows === 4 && keys.length === 2 && r.tables[keys[0]] + r.tables[keys[1]] === 4 && keys.every(k => !/\d/.test(k)), 'the look counts rows by table, numbers masked, summing to its rows: ' + JSON.stringify(r.tables));
} catch (e) { ok(false, 'the look\'s tables on a real page: ' + String(e).slice(0, 160)); }

console.log(`\n${n} checks, ${fails} failed`);
process.exit(fails ? 1 : 0);
