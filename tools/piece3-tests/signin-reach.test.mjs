// #284 (2026-12-10): a test account that couldn't REACH staging to sign in (a dropped or refused connection, a page that
// navigated while it was read, a timeout, the host's bot check) is staging's network, not the release. #369, #380, #469 and
// #472 were withdrawn or held by one such request while every other account signed in. The sign-in tries again
// (check-kit's reaching()); still unreachable, the look couldn't judge that account ("couldn't judge", incomplete when it
// alone checks a kind of page the change names), never "could sign in before and can't after". A site that answers and
// refuses still blocks, so a release that really breaks sign-in is stopped. The second before look stands in for the first.
// Run: node tools/piece3-tests/signin-reach.test.mjs   (no browser, no network)
import { compare } from '../page-audit/beforeafter.mjs';
import { transient, reaching, memberIn } from '../page-audit/check-kit.mjs';
let fails = 0, n = 0; const ok = (c, w) => { n++; console.log((c ? '  ok  ' : 'FAIL  ') + w); if (!c) fails++; };
const view = (url, who = 'member', extra = {}) => ({ url, who, advocate: 'x', size: 'phone', status: 200, names: 0, alt: 0, dialogs: [], ba: { lines: ['Same'], cards: 2, primary: [], nav: 1, controls: [], regions: {}, canaries: [] }, ...extra });
const shot = (results, signins) => ({ results, signins, seconds: 5 });
const held = { held: { hashes: [] } };
const all = { member: 'ok', contributor: 'ok', executive: 'ok', 'ops-staff': 'ok' };
const R = [view('/admin/config/releases'), view('/place/x'), view('/admin/config/releases', 'ops-staff'), view('/user/trips.php', 'contributor')];
// the errors as the verdicts recorded them
const HANG = 'Error: apiRequestContext.get: socket hang up\nCall log:\n  - → GET https://staging.trvgo.us/api/auth/session.php';
const REFUSED = 'Error: page.goto: net::ERR_CONNECTION_REFUSED at https://staging.trvgo.us/admin/login.php';
const NAV = 'Error: page.$: Execution context was destroyed, most likely because of a navigation';
const UNREACH = "Error: unreachable: member sign-in check+x@traversence.com couldn't reach the site in 3 tries (socket hang up)";
const CODE = "Error: staff sign-in TRV-0005 didn't get past the sign-in page: That code doesn't match.";
const S500 = 'Error: member sign-in check+x@traversence.com: 500 Fatal error';

// what counts as not reaching the site
for (const [e, w] of [[HANG, 'socket hang up'], [REFUSED, 'connection refused'], [NAV, 'a page that navigated as it was read'], [UNREACH, 'unreachable after its tries'], ['page.goto: Timeout 30000ms exceeded.', 'a timeout'], ['<script>document.cookie = "humans_21909=1"', "the host's bot check"]])
  ok(transient(new Error(e)), `${w} is staging's network`);
for (const [e, w] of [[CODE, 'a code turned down'], [S500, 'a 500 from the site'], ['Error: member sign-in x: 401 {"error":"Wrong password"}', 'a password turned down']])
  ok(!transient(new Error(e)), `${w} is the site's answer`);

// #472's case: contributor signed in before, the after look's first request dropped
let v = compare(shot(R, all), shot(R, all), shot(R, { ...all, contributor: HANG }), { pages: ['/user/trips.php'], ...held }, '472');
ok(v.verdict !== 'block', "#472's case: a dropped connection after isn't a block (" + v.verdict + ')');
ok(v.notes.some(x => x.startsWith('contributor couldn\'t reach staging to sign in after')), '… it says it couldn\'t judge that account');
// the sole account for admin pages, unreachable after, on an admin change: incomplete (asked again), never pass
v = compare(shot(R, all), shot(R, all), shot(R, { ...all, 'ops-staff': REFUSED, executive: UNREACH }), { pages: ['/admin/config/releases'], ...held }, 'x');
ok(v.verdict === 'incomplete', 'both staff logins unreachable after, an admin change: incomplete, never pass (' + v.verdict + ')');
v = compare(shot(R, all), shot(R, all), shot(R, { ...all, 'ops-staff': NAV }), { pages: ['/admin/config/releases'], ...held }, '380');
ok(v.verdict === 'incomplete' && !v.blocks.length, "#380's case: the page navigated while read: incomplete, no block (" + v.verdict + ')');
// a real refusal after still blocks
v = compare(shot(R, all), shot(R, all), shot(R, { ...all, 'ops-staff': CODE }), { pages: ['/place/x'], ...held }, 'y');
ok(v.verdict === 'block' && v.first.includes('could sign in before and can\'t after'), 'a code turned down after: still a block (' + v.first + ')');
v = compare(shot(R, all), shot(R, all), shot(R, { ...all, member: S500 }), { pages: ['/place/x'], ...held }, 'z');
ok(v.verdict === 'block', 'the sign-in answering 500 after: still a block');
// #469's case: ops-staff refused in the first before look, signed in in the second
const B1 = [view('/admin/config/releases'), view('/place/x')];
v = compare(shot(B1, { ...all, 'ops-staff': REFUSED }), shot(R, all), shot(R, all), { pages: ['/admin/config/releases'], ...held }, '469');
ok(v.verdict === 'pass', "#469's case: the second before look stands in for the first's missing ops-staff (" + v.verdict + ')');
ok(!v.notes.some(x => x.includes('no before look to compare')), '… its views are compared with the second before look');
// refused in both before looks: incomplete, and the note names both
v = compare(shot(B1, { ...all, 'ops-staff': REFUSED }), shot(B1, { ...all, 'ops-staff': HANG }), shot(R, all), { pages: ['/admin/config/releases'], ...held }, 'w');
ok(v.verdict === 'incomplete' && /ops-staff: before .*ERR_CONNECTION_REFUSED.*; before 2 .*socket hang up/.test(v.notes[0]), 'refused in both before looks: incomplete, and says what each said (' + v.notes[0].slice(0, 120) + ')');
// a real block on a page still wins over couldn't judge
const worse = R.map(f => f.url === '/admin/config/releases' && f.who === 'member' ? view(f.url, 'member', { status: 500 }) : f);
v = compare(shot(R, all), shot(R, all), shot(worse, { ...all, contributor: HANG }), { pages: ['/admin/config/releases'], ...held }, 'v');
ok(v.verdict === 'block', 'a real block elsewhere in the look still blocks');

// reaching(): tried again while unreachable, never on the site's answer
let calls = 0;
await reaching('t', async () => { if (++calls < 3) throw new Error('socket hang up'); }, { tries: 3, waitMs: 0 });
ok(calls === 3, 'a dropped connection is tried again until it gets through (3 tries)');
calls = 0; let err = '';
try { await reaching('t', async () => { calls++; throw new Error('net::ERR_CONNECTION_REFUSED'); }, { tries: 2, waitMs: 0 }); } catch (e) { err = e.message; }
ok(calls === 2 && err.startsWith('unreachable:') && transient(err), 'still unreachable after its tries: "unreachable:" (' + err.slice(0, 80) + ')');
calls = 0; err = '';
try { await reaching('t', async () => { calls++; throw new Error('member sign-in x: 401 nope'); }, { tries: 3, waitMs: 0 }); } catch (e) { err = e.message; }
ok(calls === 1 && err.includes('401'), "the site's answer isn't tried again");

// memberIn on a stand-in request context: a hang-up then success; a 409 bot check then success; a refusal at once
const ctxOf = (script) => { let i = 0; const resp = (st, body) => ({ status: () => st, ok: () => st < 400, text: async () => body, json: async () => JSON.parse(body) });
  const next = () => { const s = script[i++]; if (s instanceof Error) throw s; return resp(...s); };
  return { calls: () => i, request: { get: async () => next(), post: async () => next() } }; };
let c = ctxOf([new Error('apiRequestContext.get: socket hang up'), [200, '{"csrf_token":"t"}'], [200, '{"ok":true}']]);
await memberIn(c, { email: 'check+a@traversence.com', password: 'p' }, 'https://s', 'k', { tries: 3, waitMs: 0 });
ok(c.calls() === 3, 'memberIn: a hang-up on the session, then signed in');
c = ctxOf([[409, '<script>document.cookie = "humans_21909=1"; document.location.reload(true)</script>'], [200, '{"csrf_token":"t"}'], [200, '{"ok":true}']]);
await memberIn(c, { email: 'check+a@traversence.com', password: 'p' }, 'https://s', 'k', { tries: 3, waitMs: 0 });
ok(c.calls() === 3, "memberIn: the host's bot check, then signed in");
c = ctxOf([[200, '{"csrf_token":"t"}'], [401, '{"error":"Wrong password"}'], [200, '{"csrf_token":"t"}'], [200, '{}']]); err = '';
try { await memberIn(c, { email: 'check+a@traversence.com', password: 'p' }, 'https://s', 'k', { tries: 3, waitMs: 0 }); } catch (e) { err = e.message; }
ok(c.calls() === 2 && err.includes('401') && !transient(err), 'memberIn: a refusal is said at once, not tried again');
console.log(`\n${n - fails} of ${n} checks pass`); process.exit(fails ? 1 : 0);
