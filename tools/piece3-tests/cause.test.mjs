// Cause, not page, and the resend fast path (ticket #1123; Jason, 2026-11-28 and 2026-12-11). compare() on its own, no
// browser: release #528's case (a colour an earlier release introduced, drawn for the first time on a page this release's
// changed files draw) goes to the audit with its cause and never blocks; a colour in a line the release adds blocks; one
// found nowhere stays the release's; access and 0066 block whatever the cause; fastPath() confirms what withdrew the
// earlier release is resolved, on that release's before looks. Run: node tools/piece3-tests/cause.test.mjs
import { compare, causeOf, holds, liveSource, fastPath, heldHash } from '../page-audit/beforeafter.mjs';
import { mkdtempSync, mkdirSync, writeFileSync } from 'node:fs'; import { tmpdir } from 'node:os'; import path from 'node:path';

let n = 0, bad = 0; const t = (name, ok) => { n++; if (!ok) bad++; console.log((ok ? 'ok   ' : 'FAIL ') + name); };
const P = '/admin/config/thresholds';
const view = (palette, x = {}) => ({ who: 'executive', advocate: 'advocate-staff-views', url: P, size: 'desktop', status: 200, console: [], requests: [], design: { emoji: 0, tables: 0, folds: 0, contrast: 0, type: 0, palette, eg: {} }, ba: { lines: ['Thresholds'], prose: [], state: [], controls: [], regions: {}, totals: [], cards: 0, rows: 0, pins: 0, primary: [], nav: 1, canaries: [], text: 'Thresholds', words: x.words || 'Thresholds' }, ...x });
const look = (v) => ({ signins: { executive: 'ok' }, seconds: 10, results: [v] });
// the live mirror: #526's stylesheet holds #3f6212 already
const dir = mkdtempSync(path.join(tmpdir(), 'cause-')); mkdirSync(path.join(dir, 'sync-storage/css'), { recursive: true });
writeFileSync(path.join(dir, 'sync-storage/css/admin.css'), '.um-ok{color:#3F6212}\n.x{color:rgb(1, 2, 3)}\n.s{color:#abc}');
const older = liveSource(dir);
const exp = (added) => ({ pages: [P], drawn: [P], files: ['app/admin/sections.php'], held: { hashes: [] }, diff: { added, removed: [] }, olderFn: older });
const b = look(view(['#111111', '#222222']));

t('a colour in any written form: #3F6212, rgb(1, 2, 3), #abc for #aabbcc', holds('color:#3F6212;', { k: 'colour', v: '#3f6212' }) && holds('rgb(1, 2, 3)', { k: 'colour', v: '#010203' }) && holds('#abc}', { k: 'colour', v: '#aabbcc' }) && !holds('#3f62129', { k: 'colour', v: '#3f6212' }) && !holds('#abcd', { k: 'colour', v: '#aabbcc' }));
t('the live source names the file that holds it', older({ k: 'colour', v: '#3f6212' }) === 'sync-storage/css/admin.css' && older({ k: 'colour', v: '#999999' }) === '');

// #528: its changed lines draw a class; the colour is #526's, on the live site already
let v = compare(b, b, look(view(['#111111', '#222222', '#3f6212'])), exp([['app/admin/sections.php', '<span class="um-ok">48%</span>']]), '528');
t('#528\'s case: an older colour drawn for the first time passes, never a block', v.verdict === 'pass' && v.blocks_total === 0);
t('… it goes to the audit with its cause and the file it comes from', v.audit.length === 1 && v.audit[0].rule === 'design' && /older, or caused elsewhere: #3f6212 is in sync-storage\/css\/admin\.css/.test(v.audit[0].cause) && v.audit[0].owner === 'it-manager');
t('… and the verdict\'s notes say so', v.notes.some(x => /#3f6212.*passed to the audit, a Work-queue ticket, not a block/.test(x)));

v = compare(b, b, look(view(['#111111', '#222222', '#3f6212'])), exp([['app/admin/sections.php', '<span style="color:#3f6212">48%</span>']]), '900');
t('the same colour in a line the release adds blocks, with its cause', v.verdict === 'block' && v.blocks[0].rule === 'design' && /is in a line it adds \(app\/admin\/sections\.php\)/.test(v.blocks[0].cause) && !v.blocks[0].ev);

v = compare(b, b, look(view(['#111111', '#222222', '#777777'])), exp([['app/admin/sections.php', '<b>x</b>']]), '901');
t('a colour in neither the live source nor its lines stays the release\'s: it blocks', v.verdict === 'block' && /nothing shows it older/.test(v.blocks[0].cause));

v = compare(b, b, look(view(['#111111', '#222222', '#3f6212', '#777777'])), exp([['app/admin/sections.php', '<i style="color:#777777">']]), '902');
t('two new colours, one older and one its own: it blocks on its own', v.verdict === 'block' && /#777777 is in a line it adds/.test(v.blocks[0].cause));

const e0 = exp([['app/admin/sections.php', '<b>x</b>']]); delete e0.diff;
v = compare(b, b, look(view(['#111111', '#222222', '#3f6212'])), e0, '903');
t('no diff given (an older run): judged by the page, as before', v.verdict === 'block');

// access and 0066 block whatever the cause
const key = 'k'; const held = heldHash('Zz Held Burial', key);
v = compare(b, b, look(view(['#111111', '#222222'], { words: 'Thresholds Zz Held Burial' })), { ...exp([]), held: { hashes: [held] } }, '904', key);
t('0066: a held name blocks whatever the release changed', v.verdict === 'block' && v.blocks[0].rule === 'access' && /read on every page/.test(v.blocks[0].cause));
t('access is the release\'s on any page', causeOf({ rule: 'access', page: '/far' }, new Set(), { added: [] }, older).own === true);
t('layout on a page it doesn\'t reach: the audit', causeOf({ rule: 'layout', page: '/far' }, new Set([P]), { added: [] }, older).own === false);
t('layout on a page it draws, nothing to trace: the release\'s', causeOf({ rule: 'layout', page: P }, new Set([P]), { added: [] }, older).own === true);

// the resend fast path: #529 on #528's before looks
const old = { release: '528', verdict: 'block', first: 'Design rules: new colour #3f6212', blocks: [{ rule: 'design', who: 'executive', page: P, size: 'desktop', what: 'new colour #3f6212' }] };
let a = look(view(['#111111', '#222222'])); v = fastPath(compare(b, b, a, exp([]), '529'), old, a, '528');
t('fast path: what withdrew #528 is resolved: pass, and the verdict says which look it reused', v.verdict === 'pass' && v.fast.resolved === true && v.fast.reused === '528' && /^Resend fast path: release #528's before look reused .* resolved; no new before look\.$/.test(v.notes[0]));
t('… its minutes are the after look\'s only', v.seconds === 10);
a = look(view(['#111111', '#222222', '#777777'])); v = fastPath(compare(b, b, a, exp([]), '529'), old, a, '528');
t('fast path: still there: it blocks', v.verdict === 'block' && v.fast.resolved === false && /still there/.test(v.fast.line));
a = look({ ...view(['#111111', '#222222']), size: 'phone' }); v = fastPath(compare(look({ ...view(['#111111', '#222222']), size: 'phone' }), b, a, exp([]), '529'), old, a, '528');
t('fast path: the blocked view not looked at again: incomplete, never a pass', v.verdict === 'incomplete' && /not looked at again/.test(v.fast.line));
a = look(view(['#111111', '#222222'])); v = fastPath(compare(b, b, a, exp([]), '529'), old, a, '528', ['/admin/new']);
t('fast path: a page with no before look to reuse: incomplete', v.verdict === 'incomplete' && /no before look to reuse/.test(v.notes[0]));
console.log(`${n - bad} of ${n} passed`); process.exit(bad ? 1 : 0);
