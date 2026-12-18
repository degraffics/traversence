// #2175 (#1193's case): a dashboard alert on /admin/ that live data raised or cleared (ListingIdentity::recheckTick's engine alert)
// doesn't block a release; a drop of the page's own cards or rows there still does. Run: node tools/piece3-tests/beforeafter-alert-1193.test.mjs
import { compare, isDash } from '../page-audit/beforeafter.mjs';
let n = 0, bad = 0; const t = (w, ok) => { n++; if (!ok) bad++; console.log((ok ? 'ok   ' : 'FAIL ') + w); };
const view = (url, cards, alertCards, rows = 5, alertRows = 0) => ({ who: 'executive', advocate: 'advocate-staff-views', url, size: 'desktop', status: 200, console: [], requests: [], ba: { lines: ['Dashboard'], prose: [], state: [], controls: [], regions: { main: { t: 'x' } }, cards, alertCards, rows, alertRows, pins: 0, totals: [], primary: [], nav: 3, canaries: [], tables: {} } });
const look = v => ({ signins: { executive: 'ok' }, seconds: 1, results: [v] });
const run = (b, a, url = '/admin/') => compare(look(b), look(b), look(a), { pages: [url], files: ['app/ui/admin-dashboard.php'], held: { hashes: [] } }, '1');
t('isDash: /admin/ and /admin/index.php, not /admin/people.php', isDash('/admin/') && isDash('/admin/index.php') && !isDash('/admin/people.php'));
let v = run(view('/admin/', 8, 1), view('/admin/', 7, 0));
t('the engine alert card cleared by live data (8 → 7, one an alert): pass, named', v.verdict === 'pass' && v.blocks_total === 0 && v.notes.some(x => /alerts live data cleared/.test(x)));
v = run(view('/admin/', 8, 0, 5, 2), view('/admin/', 8, 0, 3, 0));
t('alert rows cleared (5 → 3, two alerts): pass', v.verdict === 'pass');
v = run(view('/admin/', 8, 0), view('/admin/', 7, 0));
t('the release lost a card of its own (8 → 7, no alert): blocks', v.verdict === 'block' && v.blocks.some(b => b.what === 'Fewer cards: 8 before, 7 after'));
v = run(view('/admin/', 8, 1), view('/admin/', 5, 0));
t('an alert cleared and the release lost 3 more cards (8 → 5): blocks', v.verdict === 'block');
v = run(view('/admin/', 8, 0), view('/admin/', 7, 1));
t('a card of its own gone while an alert appeared (8 → 7, alert after): blocks', v.verdict === 'block');
v = run(view('/admin/people.php', 8, 1), view('/admin/people.php', 7, 0), '/admin/people.php');
t('any other admin page: an alert-card drop still blocks (only the dashboard is named)', v.verdict === 'block');
console.log(bad ? bad + ' of ' + n + ' FAILED' : n + ' of ' + n + ' passed'); process.exit(bad ? 1 : 0);
