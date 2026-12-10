// tools/page-audit/test_live_read_queue.mjs — live-read's `queue` export against the Work-queue table's own answer (#402,
// config/wq) and the data API's rows. node tools/page-audit/test_live_read_queue.mjs [<traverse-3way-sync checkout>]
// With a mirror, it also checks the export still matches the live table: the tool's name, its sections and its row fields.
import { readFileSync } from 'node:fs';
import { readQueue, OPEN_SECTIONS } from './live-read-queue.mjs';
let ok = 0, bad = 0; const t = (w, p) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w); };
const row = (id, sec) => ({ id, title: `Ticket ${id}`, stage: sec === 'backlog' ? 'Planning' : 'Building', role: { name: 'Project Manager', ini: 'PM' }, area: 'Records', launch: 'Launch', status: { word: 'Open', tone: 'ok' }, sub: '', next: { label: 'Open it' } });
const lists = { needs: [1], planning: [2, 3], building: [], confirmation: Array.from({ length: 60 }, (_, i) => 100 + i) };
let counts = null;   // the table's sec=counts answer (null: the names given are used)
const asked = []; const LOG = {};
const get = async (u) => {
  asked.push(u); const q = new URL('https://x' + u).searchParams;
  if (u.startsWith('/admin/api/config/wq?') && q.get('sec') === 'counts') return counts ? { ok: true, rows: [], counts } : { ok: true, rows: [], counts: {} };
  if (u.startsWith('/admin/api/config/wq?')) { const ids = lists[q.get('sec')] || []; const p = +q.get('page'); return { ok: true, total: ids.length, rows: ids.slice(p * 25, p * 25 + 25).map((id) => row(id, q.get('sec'))) }; }
  if (u.startsWith('/admin/api/data.php?action=row&table=control_gauge_tasks')) { const id = +q.get('id'); return id === 159 ? { error: 'no' } : { row: { id, ticket: 'work', stage: 'planning', lane: 'it-manager', due_on: '2026-12-09', priority: 2, goal: 'Gate 1', session: '', owner: 'system · Project Manager', rel: '' } }; }
  if (u.startsWith('/admin/api/data.php?action=row&table=control_log')) { const k = +q.get('id'); return { row: LOG[k] || {} }; }
  if (u.startsWith('/admin/api/data.php?action=rows&table=control_log')) {   // #618: the newest first, 25 a page; another ticket's line never kept
    const id = +(q.get('q').match(/#(\d+)/) || [])[1]; const n = id === 2 ? 30 : 2; const p = +q.get('page');
    const all = Array.from({ length: n }, (_, i) => { const k = id * 1000 + i; LOG[k] = { id: k, at: `2026-12-0${1 + (i % 9)} 10:00:00`, who: 'PM', what: `Task #${id} line ${n - i}` }; return { _pk: k, _label: 'UTC', _updated: null }; });
    if (id === 1) { LOG[99] = { id: 99, at: '', who: '', what: 'Task #12 not mine' }; all.unshift({ _pk: 99, _label: '' }); }   // data.php's rows: _pk, _label (control_log's tz), _status, _updated
    return { rows: all.slice((p - 1) * 25, p * 25), total: all.length };
  }
  return { error: 'unknown' };
};
const deep = await readQueue(['needs', 'planning'], get, true);
const d2 = deep.tickets.find((x) => x.id === 2), d1 = deep.tickets.find((x) => x.id === 1);
t('#618 deep: words and creator are carried', 'what' in d2 && 'done_when' in d2 && 'created_by' in d2 && 'asked_by' in d2);
t('#618 deep: the newest 15 lines, each read from its own row, put oldest first', d2.history.length === 15 && d2.history[0][2] === 'Task #2 line 16' && d2.history[14][2] === 'Task #2 line 30' && d2.history_total === 30);
t('#618 deep: a line for another ticket (#12 for #1) is never kept', d1.history.length === 2 && !d1.history.some((h) => h[2].includes('#12')));
const q = await readQueue(OPEN_SECTIONS, get);
t('every open ticket in every open section, paged (63)', q.n === 63 && new Set(q.tickets.map((x) => x.id)).size === 63);
t('confirmation read over three pages', asked.filter((u) => u.includes('sec=confirmation')).length === 3);
asked.length = 0; counts = { needs: 1, planning: 2, renamed: 0, done: 9, _match: 3, _total: 3, 'lane:pm': 2 };
lists.renamed = [7];
const qc = await readQueue(['old', 'names'], get);
t('#628 G16: the sections come from the table\'s own counts (a renamed section is read, done and _/filter keys aren\'t, old names aren\'t asked)', qc.n === 4 && qc.tickets.some((x) => x.id === 7) && !asked.some((u) => /sec=(old|names|done)&/.test(u)));
counts = null; asked.length = 0;
t('done is never read', !asked.some((u) => u.includes('sec=done&')));
const one = q.tickets.find((x) => x.id === 2);
t('a ticket carries id, title, stage, lane, due, priority, Checklist item', one.title === 'Ticket 2' && one.stage === 'Building' && one.lane === 'it-manager' && one.due === '2026-12-09' && one.priority === 2 && one.checklist === 'Gate 1' && 'blocks' in one);
t('a row that doesn\'t read is named, not dropped', q.tickets.some((x) => x.id === 159) && q.errors.some((e) => e.startsWith('#159')));
const plain = q.tickets.find((x) => x.id === 2); t('#618: the plain export stays lean (no words, no History)', !('history' in plain) && !('what' in plain));
const q2 = await readQueue(['needs'], async () => ({ ok: false, error: { message: 'Sign in' } }));
t('a refused list is an error, not an empty success', q2.n === 0 && q2.errors[0].includes('Sign in'));
const src = readQueue.toString(); t('it runs in the page alone (no module names in its source)', !/OPEN_SECTIONS|import /.test(src) && (0, eval)('(' + src + ')').constructor.name === 'AsyncFunction');
const mirror = process.argv[2];
if (mirror) {
  const tools = readFileSync(`${mirror}/sync-app/admin/tools.php`, 'utf8'), cc = readFileSync(`${mirror}/sync-app/admin/control-console.php`, 'utf8'), js = readFileSync(`${mirror}/sync-storage/js/admin-control.js`, 'utf8');
  t('the live table reads /admin/api/config/wq (the same endpoint)', js.includes("'/admin/api/config/wq?'") && tools.includes("'config/wq' =>"));
  const secs = [...cc.slice(cc.indexOf('const TV_WQ_SECTIONS'), cc.indexOf('];', cc.indexOf('const TV_WQ_SECTIONS'))).matchAll(/'([a-z]+)' => \[/g)].map((m) => m[1]);
  t('its open sections are the live table\'s (all but done)', JSON.stringify(secs.filter((s) => s !== 'done')) === JSON.stringify(OPEN_SECTIONS));
  t('pages from 0, 25 a page, as the table asks', /page: more \? st\.page \+ 1 : 0/.test(js) && /per: 25/.test(js));
  t('the row fields it reads are the table\'s (title, stage, role, area)', ["'title'", "'stage'", "'role'", "'area'"].every((k) => tools.slice(tools.indexOf("'config/wq' =>"), tools.indexOf("'config/wq' =>") + 900).includes('[' + k)));
}
console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
