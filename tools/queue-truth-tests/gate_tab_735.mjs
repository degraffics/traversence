// tools/queue-truth-tests/gate_tab_735.mjs — #735's first withdrawal (release #699, 2026-12-17 14:56: "'verified Done this week' isn't on
// the page", /admin/config/control, desktop). The gate (beforeafter.mjs doneChecks) reads the page's drawn words (body.innerText); the
// System Control Board opens on its first view, "Is it delivering?", and keeps the Development view (#cb-dev, where the Work queue
// panel is) folded away (cb-offtab, display:none). So a check of the Work queue's words names the board's Development address,
// /admin/config/control?tab=development (admin-control.js opens that tab), which doneFor matches only by its full address.
//   node tools/queue-truth-tests/gate_tab_735.mjs     (Playwright's Chromium, no network)
import { doneFor, doneChecks } from '../page-audit/beforeafter.mjs';
import { chromium } from 'playwright';
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log('  ok  ' + n); } else { fail++; console.log('FAIL  ' + n + (got !== undefined ? ' — ' + JSON.stringify(got) : '')); } };
const checks = [{ page: '/admin/config/control?tab=development', shows: 'verified Done this week', size: 'both', who: 'executive' },
  { page: '/admin/config/control?tab=development', shows: 'of its deliveries in a row', size: 'both', who: 'executive' }];
const old = [{ page: '/admin/config/control', shows: 'verified Done this week', size: 'both', who: 'executive' }];
t('the old check names the board\'s first view', doneFor(old, '/admin/config/control', 'desktop', 'executive').length === 1);
t('the new checks are read only on the Development address', doneFor(checks, '/admin/config/control', 'desktop', 'executive').length === 0 && doneFor(checks, '/admin/config/control?tab=development', 'desktop', 'executive').length === 2);
const board = tab => `<!doctype html><style>.cb-offtab{display:none}</style><div id="cb" data-tab="${tab}"><section id="cb-deliver" class="${tab === 'deliver' ? '' : 'cb-offtab'}">Is it delivering?</section>`
  + `<section id="cb-dev" class="${tab === 'development' ? '' : 'cb-offtab'}"><section id="cb-wq"><p>172 verified Done this week · 31 closed Done with no check on record</p><p>0 of its deliveries in a row Done on live with no session rescue (the goal: 5)</p></section></section></div>`;
const b = await chromium.launch(); const p = await b.newPage();
await p.setContent(board('deliver'));
let r = await doneChecks(p, old, '/admin/config/control', 'desktop', 'executive');
t('as #699 was read: the board\'s first view hides the Work queue, so its words are not on the page', r.length === 1 && !r[0].ok && r[0].why.includes("isn't on the page"), r);
await p.setContent(board('development'));
r = await doneChecks(p, checks, '/admin/config/control?tab=development', 'desktop', 'executive');
t('on the Development view both of #735\'s words are on the page', r.length === 2 && r.every(x => x.ok), r);
await b.close();
console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
