// tools/listing-tests/open-now-line.cjs: a listing's page says open or closed now above its hours, read as its card reads it
// (Hours::status; gate 1's look, 2026-12-02: the page showed raw hours and no status while its card said "Open · Closes 9 PM").
// On the design harness (handoffs/design-harness) with listings 901 (open all day), 902 (closed every day), 903 ("Call ahead",
// unreadable): node open-now-line.cjs [base] [screens dir]
const { chromium } = require('playwright'); const fs = require('fs');
const base = process.argv[2] || 'http://127.0.0.1:8790', shots = process.argv[3] || '', TW = process.env.TW_CSS ? fs.readFileSync(process.env.TW_CSS, 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p, x) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w + (x ? '  [' + x + ']' : '')); };
(async () => { const b = await chromium.launch();
  for (const w of [390, 1280]) { const c = await b.newContext({ viewport: { width: w, height: 900 }, userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36' });
    await c.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(TW) + ';document.head.appendChild(s);})();' }));
    for (const [id, want, cls] of [[901, /^Open · Closes /, 'la-is-open'], [902, /^Closed today$/, 'la-is-closed'], [903, null, null]]) {
      const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(e.message));
      await p.goto(`${base}/listing/view.php?id=${id}`, { waitUntil: 'load' }); await p.waitForTimeout(400);
      const r = await p.evaluate(() => { const o = document.querySelector('.la-open'); const pre = document.querySelector('.la-open + .la-pre, .la-pre'); return { line: o ? o.innerText.trim() : null, cls: o && o.querySelector('span') ? o.querySelector('span').className : '', color: o && o.querySelector('span') ? getComputedStyle(o.querySelector('span')).color : '', pre: pre ? pre.innerText.trim().slice(0, 40) : '', sw: document.documentElement.scrollWidth }; });
      if (want) { t(`${w} #${id}: says "${r.line}"`, !!r.line && want.test(r.line)); t(`${w} #${id}: ${cls}, never red`, r.cls === cls && !/rgb\((1[5-9]\d|2\d\d), ([0-6]?\d), ([0-6]?\d)\)/.test(r.color), r.color); }
      else t(`${w} #${id}: hours it can't read: no open or closed line, the hours as written`, r.line === null && /Call ahead/.test(r.pre));
      t(`${w} #${id}: no sideways scroll, no script error`, r.sw <= w && !errs.length, errs[0]);
      if (shots && id === 901) { const el = await p.$('.la-open'); if (el) { const box = await el.evaluate(e => e.closest('details, section, div').getBoundingClientRect().toJSON()); await p.screenshot({ path: `${shots}/hours-${w}.png`, clip: { x: 0, y: Math.max(0, box.y - 10), width: w, height: Math.min(260, box.height + 20) } }); } }
      await p.close(); }
    await c.close(); }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0); })();
