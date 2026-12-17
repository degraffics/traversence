// gauge-requests.mjs's shape (the hourly pickup, 2026-11-23): each open request marked late past a day, approvals kept,
// nothing but items, words and times. No network: node tools/control-board-tests/gauge-requests.mjs
import { shape } from '../page-audit/gauge-requests.mjs';
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got) : '')); } };
const now = Date.parse('2026-11-24T12:00:00Z');
const [req, ap] = shape({ requests: [{ id: 1, at_utc: '2026-11-23T11:00:00Z', gauge: 'development:discovery', build: 'Discovery', item: 'A', what: 'x', was: 'fail' },
  { id: 2, at_utc: '2026-11-24T10:00:00Z', gauge: 'development:discovery', build: 'Discovery', item: 'B', what: 'y', was: 'check' }], approvals: [{ gauge: 'g', kind: 'scope', value: '', at_utc: '2026-11-24T09:00:00Z' }] }, now);
t('a request over a day old is late', req.requests[0].late === true, req.requests[0]);
t('a request under a day isn\'t', req.requests[1].late === false, req.requests[1]);
t('approvals kept as given', ap.approvals.length === 1 && ap.approvals[0].kind === 'scope');
t('no name in either file', !/who|Jason/.test(JSON.stringify([req, ap])));
const [rq] = shape({ requests: [{ id: 3, at_utc: '2026-11-22T11:00:00Z', what: 'a task', owner: 'Orders session', release: '' }, { id: 4, at_utc: '2026-11-22T11:00:00Z', what: 'b task', owner: '', release: 'x.zip' }, { id: 5, at_utc: '2026-11-22T11:00:00Z', what: 'c task', owner: '', release: '', why: 'w', source: 's' }] }, now);
t('Work queue: a task someone has, or with its release named, is never late', rq.requests[0].late === false && rq.requests[1].late === false);
t('Work queue: a day old with nobody on it is late, its why and source carried', rq.requests[2].late === true && rq.requests[2].why === 'w' && rq.requests[2].source === 's');
const [rr] = shape({ requests: [{ id: 8, at_utc: '2026-12-03T10:00:00Z', what: 'later', owner: 'system · Project Manager', release: '', ready: true, priority: 2, tier: 2 },
  { id: 9, at_utc: '2026-12-03T10:00:00Z', what: 'first', owner: 'system · Project Manager', release: '', ready: true, priority: 1, tier: 1, offered_utc: '2026-12-03T10:01:00Z' },
  { id: 7, at_utc: '2026-12-03T10:00:00Z', what: 'held', owner: 'system · Project Manager', release: '', ready: false, hold: 'Still missing: Done when' }] }, now);
t('Ready to Run: only the ready ones, priority first, for the session manager', rr.ready_to_run.map(x => x.id).join() === '9,8' && rr.ready_to_run[0].offered_utc === '2026-12-03T10:01:00Z' && rr.requests.length === 3);
t('a held one stays in requests with its hold', rr.requests[2].hold === 'Still missing: Done when');
const [r0] = shape({}, now); t('no section: empty lists, never a throw', Array.isArray(r0.requests) && r0.requests.length === 0);
const [rc] = shape({ requests: [], corrections: { types: [{ type: 'draft-data-shape', total: 3 }] } }, now);
t('the corrections tally travels into build-requests.json (item 9, #612); none: no key', rc.corrections.types[0].total === 3 && !('corrections' in r0));
// #735: the table's own fold counts and each request's fold travel as the site gives them (one computation: GaugeTasks::shown)
const [rs] = shape({ requests: [{ id: 9, at_utc: '2026-11-24T11:00:00Z', stage: 'building', shown: 'planning', shown_stage: 'Planning', status: 'Next up' }], sections: { planning: 1, building: 0 } }, now);
t('#735: the panel\'s fold counts travel as "sections"; none: no key', rs.sections.planning === 1 && rs.sections.building === 0 && !('sections' in r0));
t('#735: each request keeps its stored stage and the table\'s fold beside it', rs.requests[0].stage === 'building' && rs.requests[0].shown === 'planning' && rs.requests[0].status === 'Next up');
console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
