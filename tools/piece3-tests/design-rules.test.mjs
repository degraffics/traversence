// The design rules as code (queue move 25, part b; tools/page-audit/design-rules.mjs): each rule read on a real page in
// Chromium at 1280 and 390, and judged worse only by compare(). A small site served from here: a plain page, then one
// variant per rule. Run: node tools/piece3-tests/design-rules.test.mjs  (needs Playwright's Chromium)
import http from 'node:http';
import { chromium } from 'playwright';
import { pageCheck } from '../page-audit/page-check.mjs';
import { readingLevel, designWorse, designMisses } from '../page-audit/design-rules.mjs';
import { compare } from '../page-audit/beforeafter.mjs';

const PLAIN = 'People come here to find a place to eat. You can look at the map. You can save a place you like. Your list stays with you. '
  + 'Tap a card to see more. Each card shows the name, the town and the hours. We keep the words short so they are easy to read. Ask us if you get stuck. ';
const DENSE = 'Notwithstanding the aforementioned considerations, establishments demonstrating operational irregularities necessitate comprehensive administrative reconsideration, '
  + 'particularly regarding jurisdictional accountability, institutional responsibilities and organizational sustainability objectives, '
  + 'consequently precipitating multidimensional evaluative methodologies throughout interdepartmental communications infrastructure. ';
const css = ':root{--page:#E4DCC5;--card:#F6F1E4;--ink:#2A1D14;--meta:#7A6A52;--copper:#C85A17}body{margin:0;background:var(--page);color:var(--ink);font:16px system-ui}'
  + 'main{padding:8px}.card{background:var(--card);border:1px solid var(--meta);margin:3px}button{background:#8C3A23;color:#fff;border:0;padding:.5rem}';
const page = (v, admin) => {
  const body = [
    v === 'emoji' ? '<button>🎉 Save</button>' : '<button>Save ✎</button>',
    v === 'contrast' ? '<p style="color:#cfc6b0">This line is too faint to read on the page.</p>' : '',
    v === 'type' ? '<p style="font-size:9px">Tiny print nobody can read.</p>' : '',
    v === 'palette' ? '<div style="background:#00ff88;padding:4px">A colour from nowhere</div>' : '',
    admin ? (v === 'table' ? '<table><tr><th>Name</th></tr><tr><td>Desert Lab</td></tr></table>' : '<section class="ak-list" data-ak-table="{}"><table><tr><td>x</td></tr></table></section>') : '',
    v === 'long' ? '<section><h2>Everything</h2>' + '<p>Line of the long section.</p>'.repeat(120) + '</section>' : '<section><h2>Short</h2><p>One line.</p></section>',
    v === 'foldlong' ? '<details open><summary>Everything</summary><section><h2>Everything</h2>' + '<p>Line of the long section.</p>'.repeat(120) + '</section></details>' : '',
    '<p>' + (v === 'dense' ? DENSE.repeat(3) : PLAIN.repeat(2)) + '</p>',
  ].join('');
  return `<!doctype html><html><head><meta name=viewport content="width=device-width,initial-scale=1"><style>${css}</style></head><body><main><h1>Page</h1>${body}</main></body></html>`;
};
let V = 'base';
const srv = http.createServer((q, r) => { r.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }); r.end(page(V, q.url.startsWith('/admin'))); });
await new Promise(ok => srv.listen(0, '127.0.0.1', ok)); const SITE = 'http://127.0.0.1:' + srv.address().port;
const browser = await chromium.launch(); const ctx = await browser.newContext();
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 400) : '')); } };
const look = async (v, url, size) => { V = v; const f = await pageCheck(ctx, 'guest', url, size, { site: SITE }); f.advocate = 'advocate-guest'; f.ba = { lines: [], controls: [], regions: {} }; return f; };
try {
  const g0 = readingLevel(PLAIN.repeat(2)).grade, g1 = readingLevel(DENSE.repeat(3)).grade;
  t('reading level: plain words read low, dense ones high', g0 !== null && g0 <= 6 && g1 > 14, [g0, g1]);
  t('… too few words: no level read', readingLevel('Short words.').grade === null);
  for (const size of ['desktop', 'phone']) {
    const b = await look('base', '/', size);
    t(`${size}: the plain page reads clean (no emoji, contrast, type, off-palette colour; ✎ is a brand mark)`, b.design && !b.design.emoji && !b.design.contrast && !b.design.type && b.design.palette.length === 0 && b.design.grade !== null, b.design);
    t(`${size}: … and Site health finds nothing to fix there`, designMisses(b).length === 0, designMisses(b));
    for (const [v, k] of [['emoji', 'emoji'], ['contrast', 'contrast'], ['type', 'type'], ['palette', 'palette'], ['dense', 'reading']]) {
      const f = await look(v, '/', size); const w = designWorse(b, b, f);
      t(`${size}: ${v} made worse: it blocks under "${k}"`, w.some(x => x.k === k), { w, d: f.design });
      t(`${size}: … the same already there before: never a block`, designWorse(f, f, f).length === 0, designWorse(f, f, f));
    }
  }
  const pb = await look('base', '/', 'phone'), pl = await look('long', '/', 'phone'), pf = await look('foldlong', '/', 'phone');
  t('phone: a long section that doesn\'t fold: it blocks under "folds"', designWorse(pb, pb, pl).some(x => x.k === 'folds'), pl.design);
  t('… the same section inside a fold: no block', !designWorse(pb, pb, pf).some(x => x.k === 'folds'), pf.design);
  const ab = await look('base', '/admin/x', 'desktop'), at = await look('table', '/admin/x', 'desktop');
  t('admin: the kit\'s table component is the standard; a page\'s own table blocks under "tables"', ab.design.tables === 0 && designWorse(ab, ab, at).some(x => x.k === 'tables'), [ab.design, at.design]);
  t('admin: prose isn\'t read for a level (its words are the staff\'s tools)', ab.design.grade === null);
  // compare(): a design block on a page the release reaches; the same on a page it doesn't goes to the audit, never a block
  const B = { signins: { guest: 'ok' }, results: [pb], seconds: 1 }, A = { signins: { guest: 'ok' }, results: [await look('emoji', '/', 'phone')], seconds: 1 };
  const r1 = compare(B, B, A, { pages: ['/'] }, '1'); const r2 = compare(B, B, A, { pages: ['/other'] }, '2');
  t('compare: emoji on a page the release reaches: block, rule "design"', r1.verdict === 'block' && r1.blocks.some(x => x.rule === 'design'), { v: r1.verdict, first: r1.first });
  t('compare: … on a page it doesn\'t reach: the audit, never a block', r2.verdict !== 'block' && (r2.audit || []).some(x => x.rule === 'design'), { v: r2.verdict, audit: r2.audit });
  const old = { ...pb }; delete old.design;
  t('compare: a before look taken before these rules: never judged on them', designWorse(old, old, A.results[0]).length === 0);
} catch (e) { fail++; console.log('FAIL  ' + String(e.stack || e).split('\n').slice(0, 3).join(' ')); }
await browser.close(); srv.close();
console.log('\n' + pass + ' passed, ' + fail + ' failed'); process.exit(fail ? 1 : 0);
