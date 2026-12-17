// #2067 r2j: a verify's live read of the pages its ticket's Done when names (tools/page-audit/live-read-dw.mjs), on a local
// site: #3's case (an acknowledged trip's "Seen by" line and its Undo, an icon button whose name is only its title), #139's
// (an admin page that sends the reader to sign in: not read, said why, never a fail), a page that errors, an empty page,
// and the donewhen.py pages of #3's, #43's and #139's Done whens against the live mirror's manifests.
//   node tools/verify-reads-tests/live-read-dw.test.mjs [mirror]   (mirror: a traverse-3way-sync checkout; default ../traverse-3way-sync)
import { chromium } from 'playwright';
import http from 'node:http';
import { mkdtempSync, readFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { readDw, fileOf } from '../page-audit/live-read-dw.mjs';

const here = dirname(fileURLToPath(import.meta.url));
let pass = 0, fail = 0;
const ok = (c, what) => { c ? pass++ : fail++; console.log(`${c ? '  ok ' : 'FAIL '} ${what}`); };

const control = `<html><body><h1>System Control Board</h1><div class="trip"><span>W1 tripped: 3 failures in an hour.</span>
  <details><summary>Acknowledged</summary><span class="state">Seen by Sam, 10:02 AM (MST)</span><button title="Undo" class="ico"><svg width="16" height="16"></svg></button></details></div>
  <div class="trip"><span>W3 tripped.</span><button>Acknowledge</button></div></body></html>`;
const srv = http.createServer((q, r) => {
  if (q.url.startsWith('/admin/config/control')) { r.writeHead(200, { 'content-type': 'text/html' }); return r.end(control); }
  if (q.url.startsWith('/admin/growth/promotions')) { r.writeHead(302, { location: '/admin/login.php?next=promotions' }); return r.end(); }
  if (q.url.startsWith('/admin/login.php')) { r.writeHead(200, { 'content-type': 'text/html' }); return r.end('<html><body><h1>Staff sign in</h1><p>Email and password, then the two-step code from your authenticator app.</p></body></html>'); }
  if (q.url.startsWith('/broken')) { r.writeHead(500); return r.end('error'); }
  if (q.url.startsWith('/empty')) { r.writeHead(200, { 'content-type': 'text/html' }); return r.end('<html><body></body></html>'); }
  r.writeHead(404); r.end('no');
});
await new Promise((res) => srv.listen(0, '127.0.0.1', res));
const SITE = `http://127.0.0.1:${srv.address().port}`;
const OUT = mkdtempSync(join(tmpdir(), 'dw-'));
const browser = await chromium.launch();
try {
  const p = await (await browser.newContext()).newPage();
  const r3 = await readDw(p, { page: '/admin/config/control', who: 'executive', shows: ['Seen by', 'Undo', 'Undone: it'] }, 390, SITE, OUT);
  ok(r3.read === true && r3.why === '', "#3: the Control Board is read at 390");
  ok(r3.shows.find((x) => x.words === 'Seen by')?.found === true, "#3: 'Seen by' is found on it, inside a drawer folded shut (verify 3-261217134338 read it shut)");
  ok(r3.shows.find((x) => x.words === 'Undo')?.found === true, '#3: the Undo icon button is found by its title (no text of its own)');
  ok(r3.shows.find((x) => x.words === 'Undone: it')?.found === false, "#3: words that aren't there are said as not on it (a page read: the verify judges it)");
  const txt = readFileSync(join(OUT, r3.file), 'utf8');
  ok(/--- buttons and links by name ---\n[\s\S]*Undo/.test(txt) && /Acknowledge/.test(txt), "#3: the page's file lists its buttons by name");
  ok(existsSync(join(OUT, fileOf('/admin/config/control', 390) + '.json')) && r3.file === 'dw-admin-config-control-390.txt', 'the files are named by page and width');

  const r139 = await readDw(p, { page: '/admin/growth/promotions', who: 'executive', shows: [] }, 1280, SITE, OUT);
  ok(r139.read === false && r139.why === 'sent to sign in', "#139: a page that sends the reader to sign in isn't read, and says why");
  const r5 = await readDw(p, { page: '/broken', who: 'public', shows: [] }, 1280, SITE, OUT);
  ok(r5.read === false && r5.why === 'HTTP 500', 'a page that errors is not read (HTTP 500)');
  const r0 = await readDw(p, { page: '/empty', who: 'public', shows: [] }, 1280, SITE, OUT);
  ok(r0.read === false && /almost nothing/.test(r0.why), 'an empty page is not read');
  srv.close();
  const gone = await readDw(p, { page: '/admin/config/control', who: 'executive', shows: [] }, 1280, SITE, OUT);
  ok(gone.read === false && /not opened/.test(gone.why), 'a site that does not answer: not read, never thrown');
} finally { await browser.close(); srv.close(); }

// donewhen.py pages: the Done whens of #3, #43 and #139, against the live mirror's manifests
const mirror = process.argv[2] || join(here, '..', '..', '..', 'traverse-3way-sync');
if (existsSync(join(mirror, 'sync-app', 'admin', 'manifests.php'))) {
  const pages = (t) => JSON.parse(execFileSync('python3', [join(here, '..', 'page-audit', 'donewhen.py'), 'pages', '--mirror', mirror, '--text', t])).pages;
  const p3 = pages("on live /admin/config/control, an acknowledged trip (including a whole-workflow trip) shows 'Seen by <name>, <time>' as its state line with an Undo button; Undo reopens it unacknowledged ('Undone: it's open and unacknowledged again.'); an unacknowledged alarm shows Acknowledge and no Undo");
  ok(p3.length === 1 && p3[0].page === '/admin/config/control' && p3[0].who === 'executive' && p3[0].shows.includes('Seen by') && p3[0].sizes.join() === '1280,390', "#3: /admin/config/control, as the test Executive, at 1280 and 390, 'Seen by'");
  const p43 = pages("Service register's Gemini card says Paid tier (no 'free tier' wording) and names the prepaid balance as its cap (Thresholds gemini_balance_usd, $20 as funded by Jason's Cloud Prepay top-up; R36 covers it as a top-up first, and the setting's note says Tier 4 confirms); Operations usage and the Ledger show Gemini's counted spend in dollars against that balance; Gemini calls stop (work waits, no Claude fallback) when the month's counted spend reaches the balance");
  const got43 = p43.map((x) => x.page);
  ok(['/admin/config/register', '/admin/config/thresholds', '/admin/config/ledger'].every((x) => got43.includes(x)), `#43: the Service register, Thresholds and the Ledger are read (${got43.join(', ')})`);
  const p139 = pages("The Founder's meeting-kit page (in the admin, under promotions.php) lists the kit's five parts, each with a live pass/fail from a real check: (1) enhanced page: a test listing's page shows <meta name=robots noindex,nofollow> while its account is promotional; all five rows pass on live");
  ok(p139.some((x) => x.page === '/admin/growth/promotions'), '#139: "under promotions.php" is read as /admin/growth/promotions (the section that replaced it)');
  ok(JSON.parse(execFileSync('python3', [join(here, '..', 'page-audit', 'donewhen.py'), 'pages', '--mirror', mirror, '--brief', 'TASK BRIEF\n- Goal: x\n- Done when: /admin/config/alarms shows \'Seen by\'\n\n2. Scope'])).pages[0]?.page === '/admin/config/alarms', 'the Done when is read from the call\'s brief ("- Done when: …")');
} else console.log('  (no live mirror at ' + mirror + ': the donewhen.py pages checks were not run)');

console.log(`\n${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
