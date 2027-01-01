// tools/page-audit/live-read.mjs — a build session's read of live data (Jason, 2026-11-23: "this is why we have those
// accounts, we use them for building and audits, so we should not be reinventing things when we already have the tools to
// do our job"). It signs in as the test Executive from CHECK_ACCOUNTS (check-kit.mjs, as the page checks do), opens only
// the named admin pages, presses nothing, and saves what each page shows (its text, its links' addresses, a picture at
// 1280 and 390) to OUT. The workflow keeps OUT with the run for one day; it is never committed.
// Read-only by construction: after the sign-in, every request that isn't a GET or HEAD is refused in the browser.
// No page's words go in the run's log (the repository is public: sm-liveread-words, No-go move 1214). A session whose network can't fetch
// the artifact passes EXPECT (live-read.yml's expect: the words or pattern each page must show) and the log says only CHECK PASS/FAIL per
// page and check, and a pattern's numbers (live-read-checks.mjs); tools/page-audit/live_read_words.py <run id> reads them and deletes the log.
// READ (one per run): board (the board, W1's page, the alarms); preflight (Pre-flight's lines); orders (Back-Office → Orders) or order (one order, ORDER_ID); meta: one table's columns and their
// types from the admin's data API, TABLE its name only (letters, digits and _; the session manager, 2026-11-24, for M2's
// order_ledger.kind).
// #2067 r2j (verify): before a verify call judges, this read opens every page its ticket's Done when names (DW_PAGES, the file
// donewhen.py pages wrote from the call's brief; EXTRA_PAGES, the pages a first look said it couldn't see): admin pages as the test
// Executive, every other page signed out, at 1280 and 390. Each page's buttons are kept by name too (an icon button's title, e.g.
// Undo, is no text: #3's verify saw no Undo). A page that couldn't be read is read again once; donewhen.json says for each page
// whether it was read and whether the Done when's quoted words are on it. SCHEMA=1: the live tables' structure (config/verify_schema,
// no rows) into schema.sql, for the call's test database (#14's m2b: "no schema in the test database").
// #2263 move 20671 (Jason, 2026-12-24: "If no founder test account exists then we must have one"): AS=founder (or READ=founder) signs in
// as the test Founder (CHECK_ACCOUNTS' staff.founder) instead, for the Founder-only pages (/admin/config/directupload…); a Done-when page
// whose who is 'founder' is read as the test Founder, in its own signed-in window. The same read-only fence: every request after the
// sign-in that isn't a GET or HEAD is refused in the browser, and the site itself refuses the test Founder every ruling, approval,
// setting and money action (StaffLogin::asTest). A block without staff.founder: those pages are not read, and said so (never a pass).
import { chromium } from 'playwright';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mkdirSync, writeFileSync } from 'node:fs';
import { SITE, ACC, staffIn, checkContext } from './check-kit.mjs';
import { readQueue, OPEN_SECTIONS } from './live-read-queue.mjs';
import { look, readDw } from './live-read-dw.mjs';   // #2067 r2j: a Done-when page's read
import { hoursOf, readSiteShare, logLines } from './live-read-site-share.mjs';   // #2541: read=site-share
import { parseChecks, checkLines, badLines, dwLines, queueLines } from './live-read-checks.mjs';   // sm-liveread-words: a checked result in the log, never the words

const READ = process.env.READ || 'orders';
const ID = String(process.env.ORDER_ID || '').trim();
const TABLE = String(process.env.TABLE || '').trim();
const TICKET = /^\d{1,7}$/.test(String(process.env.TICKET || '').trim()) ? +process.env.TICKET : 0;   // verify: the call's ticket (its releases and sandbox checks)
const Q = String(process.env.ORDER_ID || '').trim();   // for rows: the search, in the order/run field
const OUT = process.env.OUT || 'live-read';
const SUPPORT_LIST = '/admin/dashboard/support?sq_st=all';   // the queue's list, every status (its filter is sq_st; the default shows only open tickets)
const PAGES = { orders: () => ['/admin/backoffice/orders'], order: () => (/^\d{1,9}$/.test(ID) ? [`/admin/backoffice/orders/${ID}`] : null),
  // IR-0001 (the session manager, 2026-11-24: confirm on live data before building loads-reply.zip): the ledger's calls to the
  // load endpoint (their time and answer), the crawler run's page, and the alarms (W1's trip after Check and start again)
  // W0's "received 250, accounted for 0" alarm (the session manager, 2026-11-24): the ledger's index calls and W0's own page (its receipts)
  w0: () => ['/admin/config/ledger?q=crawl/index', '/admin/config/control/wf-W0'],
  ir0001: () => ['/admin/config/ledger?q=crawl/loads', '/admin/insights/crawler?run=' + (/^\d{1,9}$/.test(ID) ? ID : '1290'), '/admin/config/alarms'],
  // the board's phone header (the Control Board session, 2026-11-24): the board, W1's own page (its trips after the presses)
  // and the alarm list, at 1280 and 390, for the header's counts and the side panel's look
  // the jobs (the Control Board session, 2026-11-24, queue item 7): Scheduled tasks, each job's last run and next due
  jobs: () => ['/admin/config/scheduler?panel=1'],   // drawn on its own (the router doesn't fold it into the board's tab then)
  board: () => ['/admin/config/control', '/admin/config/control/wf-W1', '/admin/config/alarms'],
  // the admin's dashboard (the session manager, 2026-11-27: the daily report's "need you now", each need with its source)
  dashboard: () => ['/admin/'],
  // Communications → Sent (0167 §2, 0172 §4.3: everything the site emailed: when, sender, subject, how it went; the address is
  // kept hashed, the body isn't kept), the newest 100 matching the order/run field (the session manager, 2026-11-27)
  sent: () => (/^[A-Za-z0-9 :().,'-]{0,60}$/.test(ID) ? ['/admin/api/comms.php?lazy=sent' + (ID ? '&q=' + encodeURIComponent(ID) : '')] : null),
  // the register and the workflows (the Data & Content session, 2026-11-27, at the CEO's ask: D.1 across 0181's area):
  // Modules (Service register), each service's stage, caps and paces; the Workflows page and each workflow's own page
  register: () => ['/admin/config/register'],
  // Pre-flight (the CEO, 2026-12-03, #200 move 216): every line, as site:envdup and the GitHub tokens' expiry, read without Jason
  preflight: () => ['/admin/config/preflight'],
  workflows: () => ['/admin/config/workflows', ...Array.from({ length: 16 }, (_, i) => `/admin/config/control/wf-W${i}`)],
  // one service's card on the register, opened in the page (its <details> set open; nothing pressed), by the name in the
  // order/run field ("Amazon Web Services"): the CEO's ask, 2026-11-27, for SES's stage, mode, cap and notices
  card: () => (/^[A-Za-z0-9 .()&'-]{2,60}$/.test(ID) ? ['/admin/config/register'] : null),
  // rows: a table's newest rows matching a search, through the admin's data API (read-only; operational tables such as
  // job_runs only: never a table of people's details; the Control Board session, 2026-11-24, for the audit clock's runs)
  // the search may instead be up to 8 row ids ("35237,35160"), or text keys as kind:number ("cluster:12,town:66"; a guide's
  // place_key, gate 3's measure, 2026-11-27): each row whole (action=row)
  // or one column's exact value as column=value ("task_id=113", #2035 r3e: a ticket's steps, which no text search finds): the rows' ids
  rows: () => (/^[a-z0-9_]{1,64}$/.test(TABLE) && !/user|member|staff|contact|client|order|payment|vault|message|mail/.test(TABLE) && /^[A-Za-z0-9_ :.,=-]{0,60}$/.test(Q)
    ? (/^[a-z_]{1,40}=[A-Za-z0-9_:.-]{1,40}$/.test(Q) ? [1, 2, 3, 4].map((pg) => `/admin/api/data.php?action=rows&table=${TABLE}&f[${Q.split('=')[0]}]=${encodeURIComponent(Q.split('=')[1])}&sort=id&dir=desc&page=${pg}`) : /^(\d+|[a-z]{1,12}:\d{1,9}|_[a-z]{1,12})(,(\d+|[a-z]{1,12}:\d{1,9}|_[a-z]{1,12})){0,7}$/.test(Q) ? Q.split(',').map((id) => `/admin/api/data.php?action=row&table=${TABLE}&id=${encodeURIComponent(id)}`) : [1, 2, 3, 4].map((pg) => `/admin/api/data.php?action=rows&table=${TABLE}&q=${encodeURIComponent(Q)}&sort=id&dir=desc&page=${pg}`)) : null),   // up to 100 rows, four pages of 25 (Jason, 2026-12-02: #42's read-only audit)
  // queue (the Builder, 2026-12-02, ticket "The Work queue back under control"): the board's Work queue, each open ticket's
  // whole row through the admin's data API (GET only), and the release records' names and states, as queue.json
  queue: () => ['/admin/config/control'],
  // queue-review (#618, item 10): the queue export plus each ticket's words, creator and History, for the consolidation batch
  'queue-review': () => ['/admin/config/control'],
  // verify (#628): a PM verify call's read (pm-task.yml): the queue export, and the pages a Done when is judged on: the alarms, each
  // job's last run and next due, Thresholds and Switches. 'queue' alone showed #367's verify no alarm or nightly run, and #744's no scheduler.
  // G16: with TICKET (the call's ticket), queue.json and ticket.json carry its releases (state, Live time, byte check) and its sandbox checks
  verify: () => ['/admin/config/control', '/admin/config/alarms', '/admin/config/scheduler?panel=1', '/admin/config/thresholds', '/admin/config/switches'],
  // schema (#2067, the CEO's ask on r4: #47's m1/m1b couldn't run on an empty test database): only the live tables' structure (no rows),
  // config/verify_schema as verify's SCHEMA=1 reads it, for pm-run's deliver job's test database; one admin page to be signed in
  schema: () => ['/admin/config/control'],
  // support (ticket #2271, the blank Support page of releases #789-#791): the Support queue as the test Executive reads it, the list and one ticket
  // (the number in the order/run field; with none, the first ticket the list links to), at 1280 and 390, each page's HTML kept with its text and picture;
  // a page with next to no text is an error, never a pass (a blank page answers 200)
  support: () => [SUPPORT_LIST, ...(/^\d{1,9}$/.test(ID) ? [`/admin/dashboard/support/${ID}`] : [])],
  // founder (#2263 move 20671): the Founder-only pages as the test Founder reads them (Direct upload, with the ticket in the order/run field)
  founder: () => [`/admin/config/directupload${/^\d{1,9}$/.test(ID) ? '?ticket=' + ID : ''}`],
  // #2541: /api/site-share.php?hours=N (#2534), read in the signed-in page below: no page is opened
  'site-share': () => (hoursOf(process.env.HOURS) ? [] : null),
  meta: () => (/^[a-z0-9_]{1,64}$/.test(TABLE) ? [`/admin/api/data.php?action=meta&table=${TABLE}`] : null) };

const fail = (m) => { console.log(`::error::${m}`); process.exit(1); };
if (!PAGES[READ]) fail(`READ must be one of: ${Object.keys(PAGES).join(', ')}.`);
const paths = PAGES[READ]();
if (!paths) fail(READ === 'site-share' ? 'For site-share, hours must be a whole number from 1 to 720.' : READ === 'card' ? 'For card, put the service\'s name (letters, digits, spaces and . ( ) & \' -) in the order/run field.' : READ === 'meta' || READ === 'rows' ? 'TABLE must be an operational table\'s name (letters, digits and _; no tables of people), and the search letters, digits and _ :.-' : 'ORDER_ID must be the order\'s number (digits only).');
const AS = READ === 'founder' || String(process.env.AS || '').trim() === 'founder' ? 'founder' : 'executive';   // #2263: the login the named pages are read as
const NAME = { executive: 'the test Executive', founder: 'the test Founder' };
const NO_FOUNDER = 'CHECK_ACCOUNTS has no staff.founder login yet (System Configuration → Test accounts: Replace sign-ins makes it and writes the secret)';
const exec = ACC?.staff?.[AS];
if (!exec) fail(AS === 'founder' ? NO_FOUNDER + '.' : 'CHECK_ACCOUNTS has no staff.executive login (System Configuration → Test accounts).');
mkdirSync(OUT, { recursive: true });

// #2067 r2j: the Done when's pages (verify only)
const dwSpec = (() => { try { return READ === 'verify' && process.env.DW_PAGES && existsSync(process.env.DW_PAGES) ? JSON.parse(readFileSync(process.env.DW_PAGES, 'utf8')) : null; } catch { return null; } })();
const dwPages = [...(dwSpec?.pages || [])];
for (const x of String(process.env.EXTRA_PAGES || '').split(/[\s,]+/).filter(Boolean)) {
  if (/^\/[\w./?=&%-]{0,200}$/.test(x) && !dwPages.some((d) => d.page === x)) dwPages.push({ page: x, who: x.startsWith('/admin') ? 'executive' : 'public', sizes: [1280, 390], shows: [], what: 'named by the first look as not read' });
}
// sm-liveread-words: what the session asked to check (EXPECT); the log gets the result, never the words
const summary = [];   // declared before EXPECT's lines use it (a bad expect logged CHECK BAD and then crashed the run: move 1228)
const EXPECT = parseChecks(process.env.EXPECT);
for (const l of badLines(EXPECT.bad)) { summary.push(l); console.log(l); }
const browser = await chromium.launch();
// sm-liveread-concurrency (incident 2027-01-01 16:41): in the workflow, the step before this one signed each login in, one run at a
// time (live-read-signin.mjs), and kept its state in SIGNED_IN; this read uses it and signs nothing in. Run by hand without it, it
// signs in itself; the site's sign-in limit ("Too many tries") ends the read with a CHECK FAIL line, never a page read failure.
const signedIn = async (who) => {
  const state = process.env.SIGNED_IN ? join(process.env.SIGNED_IN, `${who}.json`) : '';
  if (state && existsSync(state)) return checkContext(browser, { context: { viewport: { width: 1280, height: 900 }, storageState: state } });
  if (process.env.SIGNED_IN) throw new Error(`the sign-in step kept no signed-in state for ${NAME[who] || who}`);
  const c = await checkContext(browser, { context: { viewport: { width: 1280, height: 900 } } });
  try { await staffIn(c, ACC.staff[who]); } catch (e) {
    if (e.throttled && who === AS) { console.log(`CHECK FAIL sign-in throttled: the site's sign-in limit holds about ${e.throttled} s more for ${NAME[who]} (start the read again after it)`); process.exit(1); }
    throw e;
  }
  return c;
};
try {
  // one sign-in for both sizes: a two-step code works once, so a second sign-in in the same 30 s is refused
  const ctx = await signedIn(AS);
  let refused = 0;
  await ctx.route('**/*', (r) => (['GET', 'HEAD'].includes(r.request().method()) ? r.continue() : (refused++, r.abort())));   // nothing but reads from here
  const p = await ctx.newPage();
  for (const w of [1280, 390]) {
    await p.setViewportSize({ width: w, height: w > 500 ? 900 : 844 });
    for (const path of paths) {
      const res = await p.goto(SITE + path, { waitUntil: 'load', timeout: 60000 }).catch((e) => ({ status: () => 0, err: String(e) }));
      await p.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});   // the admin's tables fill in after load
      await p.waitForTimeout(800);
      // a read of several pages names each file by its page too (#628: 'board' and 'verify' kept only their last page, each written over the one before)
      const pg = paths.length > 1 && READ !== 'rows' ? '-' + path.replace(/^\/admin\/(config\/)?/, '').replace(/[?].*$/, '').replace(/\//g, '-') : '';
      const name = `${READ}${READ === 'meta' || READ === 'rows' ? '-' + TABLE : (ID ? '-' + ID : '')}${pg}-${w}`.replace(/[^A-Za-z0-9._-]+/g, '_');   // an artifact's file names: no colons, spaces or quotes (#1544's search)
      const card = READ === 'card' ? await p.evaluate((name) => {   // the register's row for that service (outside-services.php: div.os-r, data-name), its body shown; nothing pressed
        const n = name.toLowerCase();
        const r = [...document.querySelectorAll('.os-r[data-name]')].find((x) => x.dataset.name === n) || [...document.querySelectorAll('.os-r[data-name]')].find((x) => x.dataset.name.startsWith(n));
        if (!r) return null;
        r.querySelectorAll('[hidden]').forEach((x) => x.removeAttribute('hidden')); r.querySelectorAll('details').forEach((x) => { x.open = true; });
        return r.innerText;
      }, ID) : null;
      if (READ === 'card') await p.waitForTimeout(500);
      const read = await p.evaluate(look);   // its text (a card read replaces it below), links, and its buttons by name (#2067 r2j)
      if (READ === 'card') read.text = card === null ? `No card on the register whose title holds "${ID}".` : card;
      if (READ === 'verify') read.text += '\n\n--- buttons and links by name ---\n' + read.controls.join('\n') + '\n';
      writeFileSync(`${OUT}/${name}.json`, JSON.stringify({ path, width: w, status: res.status(), refused_writes: refused, ...read }, null, 1));
      writeFileSync(`${OUT}/${name}.txt`, read.text);
      if (READ === 'support') {
        writeFileSync(`${OUT}/${name}.html`, await p.content());
        if (!ID && path === SUPPORT_LIST && !paths.some((x) => x !== path)) {   // no ticket named: the newest one the list links to (all statuses, so a closed one counts; the queue moved to the Dashboard, #2263 r5a)
          const ids = (read.links || []).map((l) => /^\/admin\/dashboard\/support\/(\d+)(?:[?#].*)?$/.exec(l[1])).filter(Boolean).map((m) => +m[1]);
          const first = ids.length ? `/admin/dashboard/support/${Math.max(...ids)}` : '';
          if (first) paths.push(first);
          else console.log('support: the list links to no ticket, so only the list is read');
        }
        if (read.text.trim().length < 150) fail(`${path} at ${w}px shows next to nothing (${read.text.trim().length} characters): a blank page, not a pass.`);
      }
      try { await p.screenshot({ path: `${OUT}/${name}.png`, fullPage: true }); } catch (e) { console.log(`${w}px ${path}: no screenshot (${String(e.message || e).slice(0, 80)}); its text is kept`); }   // a long JSON page can't be shot whole (#153's check, 2026-12-02)
      const line = `${w}px ${path}: HTTP ${res.status()}, landed on ${read.url}, ${read.text.length} characters, ${read.links.length} admin links, no sideways scroll: ${read.wide} (page ${read.scrollW} wide in ${read.viewW}${read.wide ? '' : '; past the edge: ' + (read.sticksOut || []).join('; ')}), font size: body ${read.fonts?.body || '?'}, ticket number ${read.fonts?.ticketNumber || 'none on page'}, writes refused: ${refused}, layout: ${JSON.stringify(read.layout)}`;
      summary.push(line);   // the whole line (its layout, with any cut-off text) stays in the artifact's summary.txt
      console.log(`${w}px ${path}: HTTP ${res.status()}, ${read.text.length} characters, ${read.links.length} admin links, no sideways scroll: ${read.wide} (page ${read.scrollW} wide in ${read.viewW}), writes refused: ${refused}`);   // sm-liveread-words: no page text in the log
      for (const l of checkLines(EXPECT.checks, name, path, read.text)) { summary.push(l); console.log(l); }   // sm-liveread-words: PASS/FAIL only
      if (/\/admin\/login\.php/.test(read.url)) fail(`${path} sent ${NAME[AS]} back to sign in.`);
    }
  }
  if (READ === 'verify' && dwPages.length) {   // #2067 r2j: every page the Done when names, read before the call judges
    let pub = null; const pubPage = async () => { if (!pub) { pub = await checkContext(browser, { context: { viewport: { width: 1280, height: 900 } } }); await pub.route('**/*', (r) => (['GET', 'HEAD'].includes(r.request().method()) ? r.continue() : r.abort())); } return pub.newPage(); };
    // #2263: a page read as the other test login (founder or executive) signs that login in once, in its own window, with the same fence
    const other = {}; const otherPage = async (who) => {
      if (other[who] !== undefined) return other[who];
      const a = ACC?.staff?.[who]; if (!a) return (other[who] = null);
      let c; try { c = await signedIn(who); } catch (e) { console.log(`::warning::${NAME[who] || who} couldn't sign in: ${String(e.message || e).slice(0, 160)}`); return (other[who] = null); }
      await c.route('**/*', (r) => (['GET', 'HEAD'].includes(r.request().method()) ? r.continue() : r.abort()));
      return (other[who] = await c.newPage());
    };
    const out = []; let pp = null;
    for (const d of dwPages) for (const w of (d.sizes || [1280, 390])) {
      const who = d.who === 'founder' || d.who === 'executive' ? d.who : 'public';
      const pg = who === AS ? p : who === 'public' ? (pp ||= await pubPage()) : await otherPage(who);
      if (!pg) { const why = who === 'founder' ? NO_FOUNDER : `CHECK_ACCOUNTS has no staff.${who} login, or it couldn't sign in`; out.push({ page: d.page, who: d.who, width: w, what: d.what, read: false, why }); summary.push(`Done when ${w}px ${d.page} (${NAME[who]}): NOT read (${why})`); console.log(summary[summary.length - 1]); continue; }
      let r = await readDw(pg, d, w, SITE, OUT);
      if (!r.read) { await pg.waitForTimeout(20000); const again = await readDw(pg, d, w, SITE, OUT); r = { ...again, reread: true, first_why: r.why }; }   // read again once
      out.push({ page: d.page, who: d.who, width: w, what: d.what, ...r });
      const line = `Done when ${w}px ${d.page} (${NAME[who] || 'signed out'}): ${r.read ? 'read' : 'NOT read (' + r.why + ')'}${r.reread ? ', read again once' : ''}${(r.shows || []).length ? '; words: ' + r.shows.map((x) => `"${x.words}" ${x.found ? 'on it' : 'not on it'}`).join(', ') : ''}${r.read ? `; page ${r.scrollW} wide in a ${r.viewW} window (${r.wide ? 'no sideways scroll' : 'SIDEWAYS SCROLL' + ((r.sticksOut || []).length ? ', past the edge: ' + r.sticksOut.join('; ') : '')}); font size: body ${r.fonts?.body || '?'}, ticket number ${r.fonts?.ticketNumber || 'not on the page'}` : ''}${(r.checks || []).length ? '; checks: ' + r.checks.map((c) => `${c.key} ${c.ok === true ? 'passed' : c.ok === false ? 'FAILED' : 'not read'} (${c.why || c.saw || ''})`).join(', ') : ''}`;   // #2263 B3: the item's selector checks
      summary.push(line);   // the whole line (quoted words, what a check saw) stays in the artifact's summary.txt, never the log
      const dwc = dwLines(r.file ? r.file.replace(/\.txt$/, '') : `dw-${w}`, r);
      console.log(`Done when ${w}px ${d.page} (${NAME[who] || 'signed out'}): ${r.read ? 'read' : 'NOT read'}${r.reread ? ', read again once' : ''}; words ${(r.shows || []).filter((x) => x.found).length} of ${(r.shows || []).length} on it; checks ${(r.checks || []).filter((c) => c.ok === true).length} of ${(r.checks || []).length} passed${r.read ? `; page ${r.scrollW} wide in a ${r.viewW} window` : ''}`);
      for (const l of dwc) console.log(l);
      if (r.file && existsSync(`${OUT}/${r.file}`)) for (const l of checkLines(EXPECT.checks, r.file.replace(/\.txt$/, ''), d.page, readFileSync(`${OUT}/${r.file}`, 'utf8'))) { summary.push(l); console.log(l); }   // sm-liveread-words
    }
    const unread = [...new Set(out.filter((x) => !x.read).map((x) => `${x.page} at ${x.width} (${x.why})`))];
    writeFileSync(`${OUT}/donewhen.json`, JSON.stringify({ done_when: dwSpec?.done_when || '', pages: out, unread }, null, 1));
    if (pub) await pub.close();
    for (const x of Object.values(other)) if (x) await x.context().close();
  } else if (READ === 'verify') writeFileSync(`${OUT}/donewhen.json`, JSON.stringify({ done_when: dwSpec?.done_when || '', pages: [], unread: [], note: dwSpec ? 'its Done when names no page' : 'no Done when given to the read' }, null, 1));
  if ((READ === 'verify' && process.env.SCHEMA === '1') || READ === 'schema') {   // #2067 r2j: the live tables' structure (no rows) for the call's test database
    const sc = await p.evaluate(async () => {
      const out = []; let total = 0, err = '';
      for (let pg = 0; pg < 40; pg++) {
        let j; try { const r = await fetch(`/admin/api/config/verify_schema?action=list&per=100&page=${pg}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); j = await r.json(); } catch (e) { err = String(e); break; }
        if (!j || j.ok === false || !Array.isArray(j.rows)) { err = (j && j.error && (j.error.message || j.error)) || 'no rows'; break; }
        total = +(j.counts?.total ?? j.total ?? 0); out.push(...j.rows); if (j.rows.length < 100 || out.length >= total) break;
      }
      return { rows: out, total, err };
    });
    const ok = sc.rows.filter((r) => /^CREATE TABLE IF NOT EXISTS `\w+`/.test(r.create || ''));
    // a test database's tables without their foreign keys: a test's seed writes rows in its own order (the design harness has none)
    writeFileSync(`${OUT}/schema.sql`, ok.map((r) => r.create.replace(/,\s*\n\s*CONSTRAINT `[^`]*` FOREIGN KEY[^\n]*/g, '') + ';').join('\n\n') + '\n');
    writeFileSync(`${OUT}/schema.json`, JSON.stringify({ tables: ok.length, total: sc.total, error: sc.err, not_read: sc.rows.filter((r) => !ok.includes(r)).map((r) => [r.table, r.why || 'no structure']) }, null, 1));
    console.log(`schema: ${ok.length} of ${sc.total} live tables' structure${sc.err ? ' (stopped: ' + String(sc.err).slice(0, 120) + ')' : ''}`);
  }
  if (READ === 'queue' || READ === 'queue-review' || READ === 'verify') {
    const q = await p.evaluate(async ([secs, src, deep, ticket]) => {
      const readQueue = (0, eval)('(' + src + ')');   // live-read-queue.mjs's readQueue, run in the signed-in page
      const get = async (u) => { try { const r = await fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); return await r.json(); } catch (e) { return { error: String(e) }; } };
      const out = await readQueue(secs, null, deep);
      const rel = []; for (let pg = 1; pg <= 30; pg++) { const r = await get(`/admin/api/data.php?action=rows&table=site_releases&sort=id&dir=desc&page=${pg}`); const rows = r.rows || r.data?.rows || []; rel.push(...rows); if (rows.length < 25) break; }
      // #628 G16: each ticket's releases by its release move (release.json's ticket, the ticket's own release, a zip named for it;
      // never the title), each with its state, Live time (UTC) and byte check: the site's config/verify_releases (VerifyReads)
      const ids = [...new Set([...out.tickets.map((t) => t.id), ...(ticket > 0 ? [ticket] : [])])]; const byTicket = {};
      for (let i = 0; i < ids.length; i += 100) {
        const j = await get(`/admin/api/config/verify_releases?action=list&per=100&ids=${ids.slice(i, i + 100).join(',')}`);
        if (!j || j.ok === false || !Array.isArray(j.rows)) { out.errors.push(`releases by ticket: ${(j && j.error && (j.error.message || j.error)) || 'no rows'}`); break; }
        for (const r of j.rows) byTicket[r.ticket] = r.releases || [];
      }
      for (const t of out.tickets) t.releases = byTicket[t.id] || [];
      // #628 G16: the call's ticket's sandbox checks (R29: QuickBooksPay::testHere's case, read-only, as this test account), when it has any
      let sandbox = null;
      if (ticket > 0) {
        const j = await get(`/admin/api/config/sandbox_check?action=list&per=100&ticket=${ticket}`);
        sandbox = (!j || j.ok === false || !Array.isArray(j.rows)) ? { ticket, error: (j && j.error && (j.error.message || j.error)) || 'not read' } : { ticket, checks: (j.counts && j.counts.checks) || [], lines: j.rows };
      }
      return { at: new Date().toISOString(), ...out, releases: rel, releases_by_ticket: byTicket, ...(ticket > 0 ? { ticket, ticket_releases: byTicket[ticket] || [], sandbox } : {}) };
    }, [OPEN_SECTIONS, readQueue.toString(), READ === 'queue-review', READ === 'verify' ? TICKET : 0]);
    writeFileSync(`${OUT}/queue.json`, JSON.stringify(q));
    console.log(`queue: ${q.n} open tickets, ${q.releases.length} release records${q.errors.length ? '; not read: ' + q.errors.slice(0, 5).join('; ') : ''}`);
    if (q.ticket) {   // the call's ticket: its releases and sandbox checks, in their own file too (what its Done when is judged on)
      writeFileSync(`${OUT}/ticket.json`, JSON.stringify({ ticket: q.ticket, releases: q.ticket_releases, sandbox: q.sandbox }, null, 1));
      console.log(`#${q.ticket}: ${q.ticket_releases.map((r) => `#${r.id} ${r.zip} ${r.state}${r.live_at ? ' Live ' + r.live_at : ''}`).join('; ') || 'no release'}; sandbox: ${q.sandbox?.error || (q.sandbox?.checks || []).map((c) => `${c.check} ${c.ok === true ? 'shown' : c.ok === false ? 'not shown' : 'couldn\'t run'}`).join('; ') || 'no check written'}`);
      for (const l of q.sandbox?.lines || []) console.log(`  sandbox ${l.check || ''}: ${l.ok === true ? 'shown' : l.ok === false ? 'not shown' : 'couldn\'t run'} · ${l.line}`);   // the sandbox's own test data (R29), never a person's
    }
    // help plan G25: the site answered and the reader found nothing: a reader fault, exit 2 (never 1, the site unreachable), so
    // pm-task.yml posts it as its own machinery type (outcome.py MACHINERY_READER) and doesn't retry a reader that fails the same way
    if (!q.n) { console.log(`::error::The queue export read no tickets: ${q.errors[0] || 'no rows'} (the reader found no tickets: live-read-empty)`); process.exit(2); }
    for (const l of queueLines(q)) console.log(l);   // sm-liveread-words: numbers only (the repository is public); queue.json stays in the artifact
  }
  if (READ === 'site-share') {   // #2541: the endpoint's JSON as the test Executive, GET only (the route above refuses anything else)
    const hours = hoursOf(process.env.HOURS);
    await p.goto(SITE + '/admin/', { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});   // the fetch runs from the site's own origin, with its cookie
    const res = await p.evaluate(async ([src, h]) => (0, eval)('(' + src + ')')(h), [readSiteShare.toString(), hours]);
    if (res.json) writeFileSync(`${OUT}/site-share.json`, JSON.stringify(res.json, null, 1));
    const out = logLines(res, hours);
    if (res.json) for (const l of checkLines(EXPECT.checks, 'site-share', '/api/site-share.php', JSON.stringify(res.json))) { summary.push(l); console.log(l); }
    for (const l of out.lines) console.log(l);
    if (!out.ok) process.exit(1);
  }
  if (READ === 'verify' && TICKET > 0) {   // #2162: a Done when proved by the ticket's own records is read from its thread (control_ticket_sessions, GET only), kept as ticket-thread.json/.txt
    const th = await p.evaluate(async (ticket) => {
      const rows = []; let err = '';
      for (let pg = 1; pg <= 8; pg++) {
        let j; try { const r = await fetch(`/admin/api/data.php?action=rows&table=control_ticket_sessions&f[task_id]=${ticket}&sort=id&dir=asc&page=${pg}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); j = await r.json(); } catch (e) { err = String(e); break; }
        const got = (j && (j.rows || j.data?.rows)) || []; if (!got.length && pg === 1) err = (j && j.error && (j.error.message || j.error)) || 'no rows'; rows.push(...got); if (got.length < 25) break;
      }
      return { rows, err };
    }, TICKET);
    writeFileSync(`${OUT}/ticket-thread.json`, JSON.stringify({ ticket: TICKET, records: th.rows.length, error: th.err, rows: th.rows }, null, 1));
    writeFileSync(`${OUT}/ticket-thread.txt`, th.rows.map((r) => [r.at, r.role || r.session, r.kind, r.body].filter(Boolean).join(' · ')).join('\n') + '\n');
    console.log(`#${TICKET}'s thread: ${th.rows.length} records${th.err ? ' (not read: ' + String(th.err).slice(0, 100) + ')' : ''}`);
  }
  await ctx.close();
} finally { await browser.close(); }
writeFileSync(`${OUT}/summary.txt`, summary.join('\n') + '\n');
