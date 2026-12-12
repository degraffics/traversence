// A7 (Jason's ruling, 2026-12-11, #1014 move 6005): the before-and-after verdict says which visitor-facing views (public, member,
// business; never /admin) its after look changed, as "visitor_changed" ("who|page|size"). Releases::agentGate publishes an agent's
// release alone only when that list is empty; any entry holds it for the Design reviewer and its Tier 4 executive. A view the
// release reaches that couldn't be compared counts as changed (unknown is never "none").
// Run: node tools/piece3-tests/compare-visitor.test.mjs
import { compare } from '../page-audit/beforeafter.mjs';
let fails = 0, n = 0; const ok = (c, w) => { n++; console.log((c ? '  ok  ' : 'FAIL  ') + w); if (!c) fails++; };
const view = (url, lines, extra = {}) => ({ url, who: 'visitor', advocate: 'Visitor', size: 'phone', status: 200, scroll: false, edges: 0, names: 0, alt: 0, dialogs: [],
  ba: { lines, prose: [], cards: 3, rows: 0, pins: 0, totals: [], primary: ['Search'], nav: 3, controls: [{ n: 'Search', h: '/search', d: false }], regions: { main: { t: 'x' } }, canaries: [] }, ...extra });
const shot = results => ({ results, signins: { visitor: 'ok', executive: 'ok' }, seconds: 10 });
const held = { hashes: [] };
const admin = (lines) => ({ ...view('/admin/config/control', lines), who: 'executive' });
// 1. nothing visitors see changed (an admin page did): empty
let v = compare(shot([view('/', ['Home', 'Places']), admin(['Control'])]), shot([view('/', ['Home', 'Places']), admin(['Control'])]), shot([view('/', ['Home', 'Places']), admin(['Control', 'New row'])]), { pages: ['/admin/config/control'], held }, '900');
ok(Array.isArray(v.visitor_changed) && v.visitor_changed.length === 0, 'an admin-only change: visitor_changed is empty (' + JSON.stringify(v.visitor_changed) + ')');
// 2. a public page the release names changed: listed
v = compare(shot([view('/', ['Home', 'Places'])]), shot([view('/', ['Home', 'Places'])]), shot([view('/', ['Home', 'Places', 'A new heading'])]), { pages: ['/'], held }, '901');
ok(v.visitor_changed.includes('visitor|/|phone'), 'a named public page that changed: listed (' + JSON.stringify(v.visitor_changed) + ')');
// 3. a public page it doesn't name changed (drift): listed too
v = compare(shot([view('/faq.php', ['FAQ'])]), shot([view('/faq.php', ['FAQ'])]), shot([view('/faq.php', ['FAQ', 'Something else'])]), { pages: [], held }, '902');
ok(v.visitor_changed.includes('visitor|/faq.php|phone'), 'a public page it doesn\'t name that changed: listed');
// 4. a public page unchanged: not listed
v = compare(shot([view('/faq.php', ['FAQ'])]), shot([view('/faq.php', ['FAQ'])]), shot([view('/faq.php', ['FAQ'])]), { pages: ['/faq.php'], held }, '903');
ok(v.visitor_changed.length === 0, 'a public page the same before and after: not listed');
// 5. a page that opened before and is refused after: listed
v = compare(shot([view('/user/', ['Mine'])]), shot([view('/user/', ['Mine'])]), shot([view('/user/', ['Mine'], { status: 500 })]), { pages: ['/user/'], held }, '904');
ok(v.visitor_changed.includes('visitor|/user/|phone'), 'a member page that stopped opening: listed');
// 6. a page it reaches with no usable before look: "(not compared)"
v = compare(shot([view('/business/', ['Biz'], { status: 0, error: 'Timeout 30000ms' })]), shot([view('/business/', ['Biz'], { status: 0, error: 'Timeout 30000ms' })]), shot([view('/business/', ['Biz'])]), { pages: ['/business/'], held }, '905');
ok(v.visitor_changed.some(x => x.startsWith('visitor|/business/|phone')), 'a business page it reaches that couldn\'t be compared: listed (' + JSON.stringify(v.visitor_changed) + ')');
// 7. #571 (2026-12-12): a view the release reaches that refused this visitor before and after alike (the sign-in page, a 404) is
// compared: the visitor sees the same refusal, nothing changed. It sat as "(not compared)" and held an admin-only release (Access.php,
// Releases.php) on staging for a Design and a Tier 4 review of /gallery/, /pages/view.php, /stg-enter.php and /wo.php
const sign = { status: 200, ba: { ...view('/x', []).ba, landed_signin: true } };
v = compare(shot([view('/wo.php', ['Sign in'], sign), view('/gallery/', [], { status: 404 })]), shot([view('/wo.php', ['Sign in'], sign), view('/gallery/', [], { status: 404 })]),
  shot([view('/wo.php', ['Sign in'], sign), view('/gallery/', [], { status: 404 })]), { pages: ['/wo.php', '/gallery/'], held }, '906');
ok(v.visitor_changed.length === 0, 'a reached page refused before and after alike: compared, not listed (' + JSON.stringify(v.visitor_changed) + ')');
// 8. refused before, refused differently after (a 404 becomes a 500): listed
v = compare(shot([view('/gallery/', [], { status: 404 })]), shot([view('/gallery/', [], { status: 404 })]), shot([view('/gallery/', [], { status: 500 })]), { pages: ['/gallery/'], held }, '907');
ok(v.visitor_changed.includes('visitor|/gallery/|phone'), 'a reached page refused differently after: listed (' + JSON.stringify(v.visitor_changed) + ')');
console.log('\n' + (n - fails) + ' passed, ' + fails + ' failed'); process.exit(fails ? 1 : 0);
