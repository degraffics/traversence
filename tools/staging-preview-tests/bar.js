// tools/staging-preview-tests/bar.js: the site manager (js/stg-bar.js) drawn in Chromium at 1280 and 390 with a stubbed
// /api/stg-bar.php: the STAGING badge, the Review's list of the release's own pages (the one you're on marked), no
// sideways scroll. Run: node bar.js <build>/website/js/stg-bar.js [<screens dir>]
const { chromium } = require('playwright'); const fs = require('fs');
const js = fs.readFileSync(process.argv[2], 'utf8'), out = process.argv[3] || '';
const state = { ok: true, releases: [], perms: ['releases.publish'], release: { id: 385, title: 'Create new ticket: the Work queue\'s intake', tone: '', state: 'staged', state_name: 'On staging', line: 'On staging; its checks passed.',
  review: [['ui', 'UI', 'Looks right at 1280 and 390', null, '', ''], ['ux', 'UX', 'Works the way people expect', null, '', ''], ['fn', 'Functional', 'Does what it says', null, '', '']], reviewed: false, from_git: true,
  pages: ['/admin/config/control', '/faq.php', '/'], changes: [['The intake', '/admin/config/control']], files: ['app/lib/TicketIntake.php'], checks: [], notes: [], why: '', acts: [['publish', 'Publish now', 1]], admin: '' } };
(async () => {
  const b = await chromium.launch(); let ok = 0, bad = 0; const t = (w, c) => { c ? ok++ : bad++; console.log((c ? 'ok   ' : 'FAIL ') + w); };
  for (const w of [1280, 390]) {
    const p = await b.newPage({ viewport: { width: w, height: 800 } });
    p.on('pageerror', e => console.log('pageerror', e.message)); p.on('console', m => m.type() === 'error' && console.log('console', m.text()));
    await p.route('**/*', r => r.request().url().includes('/api/stg-bar.php') ? r.fulfill({ contentType: 'application/json', body: JSON.stringify(state) })
      : r.fulfill({ contentType: 'text/html', body: '<!doctype html><meta name=viewport content="width=device-width,initial-scale=1"><body style="margin:0"><h1>A page</h1><div id="tv-stg-bar"></div></body>' }));
    await p.goto('http://staging.bench/admin/config/control'); await p.addScriptTag({ content: js }); await p.waitForSelector('.sm-env');
    t(w + ': the bar says STAGING · not live', (await p.textContent('.sm-env')).includes('STAGING · not live'));
    await p.click('text=Review (3 to go)'); await p.waitForSelector('text=Its pages: open each before your verdict');
    t(w + ': Review lists its own pages, the one you\'re on marked', (await p.textContent('#tv-stg-bar .sm-panel')).includes('/admin/config/control (you are here)') && await p.isVisible('#tv-stg-bar a[href="/faq.php"]'));
    t(w + ': the three verdicts are still there', await p.isVisible('text=Approve UI') && await p.isVisible('text=Approve Functional'));
    const sw = await p.evaluate(() => document.documentElement.scrollWidth); t(w + ': no sideways scroll (' + sw + ')', sw <= w);
    if (out) await p.screenshot({ path: `${out}/bar-${w}.png` });
    await p.close();
  }
  console.log(`\n${ok} passed, ${bad} failed`); await b.close(); process.exit(bad ? 1 : 0);
})();
