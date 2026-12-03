// The before-and-after screens (queue move 25, part d; tools/page-audit/ba-screens.mjs): from the look's own full-page
// shots, the pages the release draws (the Done-when checks' first), at 1280 and 390, before and after, small JPEGs cut to
// their top, listed for the verdict, the newest releases kept. Run: node tools/piece3-tests/ba-screens.test.mjs
import { chromium } from 'playwright';
import { mkdtempSync, mkdirSync, existsSync, statSync, readdirSync } from 'node:fs';
import { tmpdir } from 'node:os'; import path from 'node:path';
import { screens, pick, shotName, KEEP, MAX_PAGES } from '../page-audit/ba-screens.mjs';
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 400) : '')); } };
const dir = mkdtempSync(path.join(tmpdir(), 'bas-')); const B = path.join(dir, 'b'), A = path.join(dir, 'a'), OUT = path.join(dir, 'screens');
mkdirSync(B); mkdirSync(A);
try {
  const exp = { pages: ['/', '/admin/config/control', '/plans.php', '/x', '/y'], drawn: ['/', '/admin/config/control', '/plans.php', '/x'], done_when: [{ page: '/plans.php' }] };
  t('pick: the Done-when page first, then what it draws; the home page only when it draws nothing else; at most ' + MAX_PAGES, JSON.stringify(pick(exp)) === JSON.stringify(['/plans.php', '/admin/config/control', '/x']), pick(exp));
  t('pick: a release drawing only the home page shows it', JSON.stringify(pick({ drawn: ['/'], pages: ['/'] })) === '["/"]');
  const br = await chromium.launch(); const p = await br.newPage();
  for (const [d, color] of [[B, '#E4DCC5'], [A, '#F6F1E4']]) for (const [who, url] of [['guest', '/plans.php'], ['executive', '/admin/config/control']]) for (const [size, w] of [['desktop', 1280], ['phone', 390]]) {
    await p.setViewportSize({ width: w, height: 900 }); await p.setContent(`<body style="margin:0;background:${color};height:5000px"><h1>${url}</h1></body>`);
    if (!(d === B && url.startsWith('/admin'))) await p.screenshot({ path: path.join(d, shotName(who, url, size)), fullPage: true });   // a new admin page: no before
  }
  await br.close();
  const list = await screens({ release: '501', exp, before: B, after: A, out: OUT });
  t('four rows: two pages at 1280 and 390 (no shots for /x)', list.length === 4 && list.every(r => [1280, 390].includes(r.size)), list);
  const plan = list.find(r => r.page === '/plans.php' && r.size === 390);
  t('a page with both: before and after, JPEGs, small', plan.before.endsWith('-390-before.jpg') && plan.after.endsWith('-390-after.jpg') && statSync(plan.after).size < 60000, plan);
  const adm = list.find(r => r.page === '/admin/config/control' && r.size === 1280);
  t('a page new in the release: after only, as the Executive', adm.before === '' && adm.after && adm.who === 'executive', adm);
  for (let i = 1; i <= KEEP + 2; i++) mkdirSync(path.join(OUT, String(i)), { recursive: true });
  await screens({ release: '502', exp, before: B, after: A, out: OUT });
  const left = readdirSync(OUT).filter(x => /^\d+$/.test(x));
  t('only the newest ' + KEEP + ' releases\' screens stay', left.length === KEEP && left.includes('502') && left.includes('501') && !left.includes('1'), left.length);
} catch (e) { fail++; console.log('FAIL  ' + String(e.stack || e).split('\n').slice(0, 3).join(' ')); }
console.log('\n' + pass + ' passed, ' + fail + ' failed'); process.exit(fail ? 1 : 0);
