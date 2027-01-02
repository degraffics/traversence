// tools/listing-crm-tests/r1-render.mjs <app> — Listing CRM R1 (#661) in a browser at 1280 and 390: the real signup page
// (website/listing/news.php), its endpoint and the real portal section (app/business/subscribers.php) in a copy of the tree, with
// r1-harness/ standing in for the site's bootstrap and shell, on MariaDB (MYSQL_TEST_DSN). It presses every new button once: Sign up,
// Send the link again, Confirm my email, Save in the settings (a way stopped), Pause everything, Come back, Stop everything, and in the
// portal Add topic, Rename (and Esc), Retire (with its confirmation, and its ×), Bring back and Stop calling; Print labels and
// Copy link are present but not pressed (the browser's own dialogs). No sideways scroll at either width. Screenshots go to R1_SHOTS when set.
import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs'; import os from 'node:os'; import path from 'node:path';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const app = path.resolve(process.argv[2] || ''); const root = path.dirname(app);
if (!fs.existsSync(path.join(app, 'lib/Subscribers.php'))) { console.error('usage: r1-render.mjs <app>'); process.exit(2); }
const dsn = process.env.MYSQL_TEST_DSN; if (!dsn) { console.error('set MYSQL_TEST_DSN'); process.exit(2); }
const here = path.dirname(new URL(import.meta.url).pathname), H = path.join(here, 'r1-harness');
const T = fs.mkdtempSync(path.join(os.tmpdir(), 'r1r-'));
fs.cpSync(app, path.join(T, 'app'), { recursive: true }); fs.cpSync(path.join(root, 'website'), path.join(T, 'website'), { recursive: true });
fs.copyFileSync(path.join(H, 'bootstrap.php'), path.join(T, 'app/bootstrap.php'));
fs.copyFileSync(path.join(H, 'page-shell.php'), path.join(T, 'app/ui/page-shell.php'));
fs.copyFileSync(path.join(H, 'SesMail.php'), path.join(T, 'app/lib/SesMail.php'));
fs.mkdirSync(path.join(T, 'website/_r1'));
for (const f of ['portal.php', 'api.php', 'session.php', 'seed.php']) fs.copyFileSync(path.join(H, f), path.join(T, 'website/_r1', f));
fs.copyFileSync(path.join(H, 'router.php'), path.join(T, 'website/router.php'));
const db = 'tv_r1r_' + process.pid, mails = path.join(T, 'mails.txt');
const env = { ...process.env, R1_DSN: dsn, R1_DB: db, R1_USER: process.env.MYSQL_TEST_USER || 'root', R1_PASS: process.env.MYSQL_TEST_PASS || '', R1_MAILS: mails };
const sql = (q) => execFileSync('php', ['-r', `$p=new PDO(getenv("R1_DSN"),getenv("R1_USER"),getenv("R1_PASS"));$p->exec(${JSON.stringify(q)});`], { env });
sql(`CREATE DATABASE ${db}`);
const seed = JSON.parse(execFileSync('php', [path.join(T, 'website/_r1/seed.php')], { env }).toString());
const port = 8600 + (process.pid % 300);
const srv = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', path.join(T, 'website'), path.join(T, 'website/router.php')], { env, stdio: 'ignore' });
let fail = 0, n = 0; const ok = (c, what) => { n++; if (!c) { fail++; console.log('FAIL ' + what); } };
const shots = process.env.R1_SHOTS || '';
const base = `http://127.0.0.1:${port}`;
const lastLink = (w) => { const t = fs.readFileSync(mails, 'utf8'); const m = [...t.matchAll(new RegExp('news\\.php\\?' + w + '=([a-f0-9]{48})', 'g'))]; return m.length ? m[m.length - 1][1] : ''; };
try {
  await new Promise((r) => setTimeout(r, 600));
  const b = await chromium.launch();
  for (const w of [1280, 390]) {
    const p = await b.newPage({ viewport: { width: w, height: 900 } });
    const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
    const wide = async (what) => { const sw = await p.evaluate(() => document.documentElement.scrollWidth); ok(sw <= w, `${what} at ${w}: no sideways scroll (${sw})`); };
    const shot = async (name) => { if (shots) await p.screenshot({ path: path.join(shots, `listing-crm-r1-${name}-${w}.png`), fullPage: true }); };
    // the signup page
    await p.goto(`${base}/listing/news.php?id=10`); await wide('signup');
    ok(await p.locator('input[name="ways"]:checked').count() === 0 && await p.locator('input[name="topics"]:checked').count() === 0, `nothing ticked for them (${w})`);
    ok(await p.locator('.nw-disc').count() === 4, `each way shows its words (${w})`);
    ok(!(await p.isVisible('[data-nw-after]')), `no empty card under the form before Sign up (${w}; No-go 6129 (3))`);
    await p.fill('#nw-name', 'Rae Quinn ' + w);
    await p.check('input[name="ways"][value="email"]'); await p.fill('input[name="email"]', `rae${w}@example.com`);
    await p.check('input[name="ways"][value="call"]'); await p.fill('.nw-more[data-for="call"] input[name="phone"]', '(928) 555-0100');
    await p.check('input[name="topics"] >> nth=0');
    const q = await p.textContent('label[for="nw-q"]'); const [, a1, a2] = q.match(/(\d+) \+ (\d+)/); await p.fill('#nw-q', String(+a1 + +a2));
    await shot('signup');
    await p.waitForTimeout(4200);   // the form's minimum time
    await p.click('[data-nw-signup] .nw-b.go');
    await p.waitForSelector('[data-nw-after]:not([hidden])');
    ok((await p.textContent('[data-nw-after]')).includes(`rae${w}@example.com`), `Sign up: check your email (${w})`);
    ok(!(await p.isVisible('[data-nw-signup]')), `the form is gone after Sign up (${w}; No-go 6129 (2))`);
    const newText = (await p.textContent('[data-nw-after]')).replaceAll(`rae${w}@example.com`, '@');
    ok(!(await p.locator('[data-nw-after] a[href*="?s="]').count()), `an email signup shows no settings link before confirming (${w})`);
    await wide('sent'); await shot('sent');
    await p.click('[data-nw-again]'); await p.waitForTimeout(500);
    ok((fs.readFileSync(mails, 'utf8').match(new RegExp(`Hi Rae Quinn ${w}`, 'g')) || []).length === 2, `Send the link again sent one more (${w})`);
    // confirm by the press, never the GET
    const ck = lastLink('confirm'), sk = lastLink('s');
    await p.goto(`${base}/listing/news.php?confirm=${ck}`); await wide('confirm'); await shot('confirm');
    ok(!(await p.isVisible('[data-nw-confirmed]')) && !(await p.isVisible('[data-nw-cm]')), `"Confirmed:" isn't shown before the press (${w}; No-go 6129 (1))`);
    await p.click('[data-nw-yes]'); await p.waitForSelector('[data-nw-confirmed]:not([hidden])');
    ok(await p.isVisible('[data-nw-confirmed]') && !(await p.isVisible('[data-nw-confirm]')), `Confirmed shows after the press, the question goes (${w})`);
    ok(await p.isVisible('[data-nw-cm]'), `Confirm my email: calls on too (${w})`);
    // the settings link
    await p.goto(`${base}/listing/news.php?s=${sk}`); await wide('settings'); await shot('settings');
    await p.uncheck('input[name="ways"][value="call"]'); await p.click('[data-nw-save] .nw-b.go'); await p.waitForLoadState('load'); await p.waitForTimeout(400);
    ok((await p.textContent('[data-nw-save]')).includes('Stopped'), `Save: calls stopped at once (${w})`);
    await p.click('[data-nw-act="pause"]'); await p.waitForTimeout(700);
    ok((await p.textContent('[data-nw-save]')).includes('Paused'), `Pause everything (${w})`);
    await p.click('[data-nw-act="resume"]'); await p.waitForTimeout(700);
    await p.click('[data-nw-act="stop"]'); await p.waitForSelector('.tv-ask-yes, [data-tv-ask-yes], .ta-yes, button:has-text("Stop everything") >> nth=1', { timeout: 3000 }).catch(() => {});
    const yes = p.locator('button:has-text("Stop everything")'); if (await yes.count() > 1) await yes.last().click();
    await p.waitForTimeout(800);
    ok(!(await p.locator('input[name="ways"]:checked').count()), `Stop everything: every way off (${w})`);
    // No-go 6134 (3): an email already signed up gets the same page as a new one
    await p.goto(`${base}/listing/news.php?id=10`);
    await p.fill('#nw-name', 'Someone Else'); await p.check('input[name="ways"][value="email"]'); await p.fill('input[name="email"]', `rae${w}@example.com`);
    await p.check('input[name="ways"][value="call"]'); await p.fill('.nw-more[data-for="call"] input[name="phone"]', '(928) 555-0111');
    await p.check('input[name="topics"] >> nth=1');
    { const q2 = await p.textContent('label[for="nw-q"]'); const [, b1, b2] = q2.match(/(\d+) \+ (\d+)/); await p.fill('#nw-q', String(+b1 + +b2)); }
    await p.waitForTimeout(4200); await p.click('[data-nw-signup] .nw-b.go'); await p.waitForSelector('[data-nw-after]:not([hidden])');
    ok((await p.textContent('[data-nw-after]')).replaceAll(`rae${w}@example.com`, '@') === newText, `a known email: the same page as a new signup (${w})`);
    // No-go 6156 (3): a suppressed listing reads as not found
    await p.goto(`${base}/listing/news.php?id=12`);
    ok((await p.textContent('.nw')).includes('couldn\'t find that business') && !(await p.textContent('.nw')).includes('Hidden Theater') && !(await p.locator('[data-nw-signup]').count()), `a suppressed listing: not found (${w})`);
    // the portal
    await p.goto(`${base}/business/10/subscribers`); await wide('portal'); await shot('portal');
    ok((await p.textContent('#sb-list')).includes('Dana Reyes') && (await p.textContent('#sb-calls')).includes('(602) 555-0142') && (await p.textContent('#sb-labels')).includes('Lee Park'), `portal: list, call list, labels (${w})`);
    await p.fill('[data-sb-add] input', 'Members Night ' + w); await p.click('[data-sb-add] .ak-b'); await p.waitForTimeout(900);
    ok((await p.textContent('#sb-topics')).includes('Members Night ' + w), `Add topic (${w})`);
    const row = p.locator('[data-t-row]').filter({ hasText: 'Members Night ' + w });
    await row.locator('[data-sb-rename]').click(); await p.keyboard.press('Escape'); ok(await row.locator('form').count() === 0, `Rename closes on Esc (${w})`);
    await row.locator('[data-sb-rename]').click(); await row.locator('form input').fill('Members Nights ' + w); await row.locator('form .ak-b.go').click(); await p.waitForTimeout(900);
    ok((await p.textContent('#sb-topics')).includes('Members Nights ' + w), `Rename (${w})`);
    const row2 = p.locator('[data-t-row]').filter({ hasText: 'Members Nights ' + w });
    await row2.locator('[data-sb-act="topic_retire"]').click(); await p.waitForTimeout(300);
    await p.keyboard.press('Escape'); await p.waitForTimeout(300);
    ok(await p.locator('[data-t-row]').filter({ hasText: 'Members Nights ' + w }).count() === 1, `Retire's question closes on Esc, nothing retired (${w})`);
    await row2.locator('[data-sb-act="topic_retire"]').click(); await p.waitForTimeout(300);
    await p.locator('button:has-text("Retire")').last().click(); await p.waitForTimeout(900);
    ok((await p.textContent('#sb-topics')).includes('retired'), `Retire (${w})`);
    await p.locator('.sb-ret').filter({ hasText: 'Members Nights ' + w }).locator('[data-sb-act="topic_back"]').click(); await p.waitForTimeout(900);
    ok(await p.locator('[data-t-row]').filter({ hasText: 'Members Nights ' + w }).count() === 1, `Bring back (${w})`);
    if (w === 390) {
      await p.click('#sb-calls > summary'); await p.locator('[data-sb-act="stop_call"]').first().click(); await p.waitForTimeout(300);
      await p.locator('button:has-text("Stop calling")').last().click(); await p.waitForTimeout(900);
      ok(!(await p.textContent('#sb-calls')).includes('(602) 555-0142'), 'Stop calling');
    }
    ok(await p.locator('[data-sb-print]').count() === 1 && await p.locator('[data-sb-copy]').count() === 1, `Print labels and Copy link shown (${w})`);
    ok(errs.length === 0, `no script errors (${w}): ${errs.join(' | ')}`);
    await p.close();
  }
  await b.close();
} finally { srv.kill(); try { sql(`DROP DATABASE ${db}`); } catch (x) {} fs.rmSync(T, { recursive: true, force: true }); }
console.log(fail ? `FAILED ${fail} of ${n}` : `PASS ${n} checks`); process.exit(fail ? 1 : 0);
