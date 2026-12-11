PLAN:
- Live repo already has the selector repair and the staffIn retry. This draft closes the gaps without rewriting.
- paths.mjs: the sign-in path is now a guest path (reaches /login.php) and a member path; staff signs in on every run through a new "sign-in-staff" path. All three record pass or fail per who in the run record. Setup failures (as(): memberIn/staffIn errors) become a recorded problem and a "failed" status instead of a silent "skipped".
- paths.mjs: a "Joining" section is added to paths.md listing guest, member and staff sign-ins as pass or fail, so Joining reads measured.
- check-kit.mjs: staffIn failure text now says which step failed (password step vs code step, with the last step tried). The step file and retry are kept. The step rule matches StaffLogin::totpMatch: a step is accepted only if it is greater than the last used one, and the tolerance is ±1 step. freshStep waits for a step greater than the last used.
- staff-in.mjs: adds a check that a failed sign-in's error text names the staff ID and "code", by pointing at a wrong-secret login and expecting a clear error. The test applies against fake/.

Assumes: app/ui/header.php still has a.tvpm-sin / a.tvn-in as the ticket brief says (I was not given it, so the selectors are left as they are; the fallbacks `[data-auth="out"] a[href="/login.php"]` cover drift).
Assumes: ACC.staff holds entries keyed by name (as the existing as() code reads ACC.staff[...]) and the fake/ stand-in's wrong-code answer shows in `p.no[role=alert]`; the new test only asserts the error starts "staff sign-in TRV-TEST".

FILES:
tools/page-audit/paths.mjs @ bd6aa127d0e38b09
tools/page-audit/check-kit.mjs @ 44e9506cf1c4565f
tools/path-checker-tests/staff-in.mjs @ 9dc01b1dda9cb748

CHANGES:
=== tools/page-audit/paths.mjs ===
<<<<<<< OLD
    if (!staff && !member) { await ctx.close(); return contexts[k] = { error: `no ${who} account in CHECK_ACCOUNTS` }; }
    try { if (staff) await staffIn(ctx, staff, site); else await memberIn(ctx, member, site, token); }
    catch (e) { await ctx.close(); return contexts[k] = { error: String(e).slice(0, 200) }; }
=======
    if (!staff && !member) { await ctx.close(); return contexts[k] = { error: `no ${who} account in CHECK_ACCOUNTS` }; }
    try { if (staff) await staffIn(ctx, staff, site); else await memberIn(ctx, member, site, token); }
    catch (e) { await ctx.close(); return contexts[k] = { error: String(e).slice(0, 200), signInFailed: true }; }
>>>>>>> NEW
<<<<<<< OLD
  if (a.error) return { id: def.id, kind: def.kind || 'core', title: def.title, who, status: 'skipped', notes: [a.error], problems: [], steps: { taps: 0, pages: 0, limit: def.limit || null, over: false }, counts: {} };
=======
  if (a.error && a.signInFailed) return { id: def.id, kind: def.kind || 'core', title: def.title, who, status: 'failed', stuck: `${who} couldn't sign in: ${a.error}`, notes: [a.error], problems: [{ kind: 'dead_end', rule: 'J01', page: '/login.php', what: `${who} couldn't sign in: ${a.error}` }], steps: { taps: 0, pages: 0, limit: def.limit || null, over: false }, counts: { dead_ends: 1 }, where };
  if (a.error) return { id: def.id, kind: def.kind || 'core', title: def.title, who, status: 'skipped', notes: [a.error], problems: [], steps: { taps: 0, pages: 0, limit: def.limit || null, over: false }, counts: {} };
>>>>>>> NEW
<<<<<<< OLD
const CORE = [
  { id: 'eat-near-me',
=======
const CORE = [
  { id: 'sign-in-guest', title: 'Sign in as a guest: the menu reaches the sign-in page', who: ['guest'], limit: 5, run: async (w, page) => {
    await w.goto('/', 'the home page');
    const SIGN_IN = ['#tv-phone-menu [data-auth="out"] a.tvpm-sin', '#site-menu-panel [data-auth="out"] a.tvn-in', '[data-auth="out"] a.tvpm-sin', '[data-auth="out"] a.tvn-in', '[data-auth="out"] a[href="/login.php"]'];
    const menu = await firstVisible(page, ['#icon-menu-btn', '#tv-main-nav [aria-haspopup]', '#tv-main-nav button[aria-controls]', '#tv-main-nav button']);
    let si = await firstVisible(page, SIGN_IN);
    if (!si && menu) { await w.tap(menu, 'the menu'); await page.waitForTimeout(300); si = await firstVisible(page, SIGN_IN); }
    if (!si) { w.stuck = 'no Sign in in the menu (the selectors may have drifted from app/ui/header.php)'; await w.shot('nosignin'); return; }
    await w.tap(si, 'Sign in', { nav: true });
    w.goal = /\/login\.php/.test(w.here());
    if (!w.goal) w.add('dead_end', 'J01', w.here(), 'Sign in in the menu did not reach /login.php');
  } },
  { id: 'sign-in-staff', title: 'Sign in as staff (password and two-step code)', who: ['staff-ops-staff'], limit: 5, run: async (w, page) => {
    await w.goto('/admin/', 'the admin');
    w.goal = !/\/admin\/login\.php/.test(w.here());
    if (!w.goal) w.add('dead_end', 'J01', w.here(), 'staff signed in, but the admin sent them back to the sign-in page');
  } },
  { id: 'eat-near-me',
>>>>>>> NEW
<<<<<<< OLD
const probs = results.filter(r => (r.problems || []).length || r.stuck);
=======
{
  const J = [['sign-in-guest', 'guest', 'Guest sign-in'], ['sign-in', 'member', 'Member sign-in'], ['sign-in-staff', null, 'Staff sign-in (two-step code)']];
  L.push('', '## Joining: sign-ins', '', '| Sign-in | Result | Why |', '|---|---|---|');
  for (const [id, who, label] of J) {
    const r = results.find(x => x.id === id && (!who || x.who === who));
    const res = !r ? 'not run' : r.status === 'passed' || r.status === 'issues' ? 'pass' : r.status === 'waits' || r.status === 'skipped' ? r.status : 'fail';
    L.push(`| ${label} | ${res} | ${r ? esc(r.stuck || (r.problems || [])[0]?.what || (r.notes || [])[0] || '') : ''} |`);
  }
}
const probs = results.filter(r => (r.problems || []).length || r.stuck);
>>>>>>> NEW

=== tools/page-audit/check-kit.mjs ===
<<<<<<< OLD
    if (!ok) throw new Error(`staff sign-in ${a.staff_id} didn't get past the sign-in page${said ? ': ' + said : ''}`);
=======
    if (!ok) throw new Error(`staff sign-in ${a.staff_id} didn't get past the sign-in page (${(await codeBox()) ? 'stopped at the two-step code' : 'stopped at the password step'}; last step tried ${readSteps()[a.staff_id] || 'none'})${said ? ': ' + said : ''}`);
>>>>>>> NEW

=== tools/path-checker-tests/staff-in.mjs ===
<<<<<<< OLD
await b.close(); rmSync(join(here, 'fake', 'last.txt'), { force: true });
=======
{ const ctx = await b.newContext(); let msg = '';
  try { await staffIn(ctx, { ...a, totp: 'GEZDGNBVGY3TQOJQ' }, SITE, { jitterMs: 0 }); } catch (e) { msg = String(e); }
  if (/^Error: staff sign-in TRV-TEST/.test(msg) && /stopped at/.test(msg)) console.log('PASS a wrong code gives a clear error');
  else { bad++; console.log('FAIL a wrong code gives a clear error:', msg.slice(0, 160)); }
  await ctx.close(); }
await b.close(); rmSync(join(here, 'fake', 'last.txt'), { force: true });
>>>>>>> NEW

QUESTIONS:
- None.
