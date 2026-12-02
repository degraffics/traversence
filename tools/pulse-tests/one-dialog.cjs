// tools/pulse-tests/one-dialog.cjs: Pulse's case opened in place is part of the page, not a dialog, so a tool opened from it
// in the side panel is the one dialog on screen (gate 1's "Staff: decide a report" saw "2 dialogs open on top of each other";
// paths.mjs look() counts [role=dialog] and [aria-modal=true]). Work on it still carries the case to the drawer, a real dialog.
// On the design harness (handoffs/design-harness), staff session: node one-dialog.cjs [base]
const { chromium } = require('playwright'); const fs = require('fs');
const base = process.argv[2] || 'http://127.0.0.1:8790', TW = process.env.TW_CSS ? fs.readFileSync(process.env.TW_CSS, 'utf8') : '';
let ok = 0, bad = 0; const t = (w, p, x) => { p ? ok++ : bad++; console.log((p ? 'ok   ' : 'FAIL ') + w + (x ? '  [' + x + ']' : '')); };
const dialogs = (p) => p.evaluate(() => {   // as paths.mjs look() counts them
  const vis = el => { const r = el.getBoundingClientRect(), s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && !el.closest('[hidden]'); };
  return [...document.querySelectorAll('[role=dialog], [aria-modal=true], dialog[open], .tvj')].filter(vis).filter((d, i, a) => !a.some(o => o !== d && o.contains(d))).map(d => d.className.split(' ')[0]);
});
(async () => {
  const b = await chromium.launch();
  for (const w of [1280, 390]) {
    const c = await b.newContext({ viewport: { width: w, height: 900 }, userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36' });
    await c.addCookies([{ name: 'traversence_session', value: 'harness0000000000000000000000', url: base }]);
    await c.route(/cdn\.tailwindcss\.com/, r => r.fulfill({ contentType: 'application/javascript', body: 'window.tailwind={};(function(){var s=document.createElement("style");s.textContent=' + JSON.stringify(TW) + ';document.head.appendChild(s);})();' }));
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(e.message));
    await p.goto(base + '/admin/dashboard/stream', { waitUntil: 'load' }); await p.waitForTimeout(1000);
    const row = p.locator('.ps-row[data-key^="' + (process.env.ROW || 'dailyrep:') + '"]').first();
    t(`${w}: a case row to open`, await row.isVisible().catch(() => false));
    await row.click(); await p.waitForTimeout(900);
    const inplace = await p.evaluate(() => { const c = document.querySelector('.pb-case'); return { under: !!c.closest('.ps-open'), role: c.getAttribute('role'), modal: c.getAttribute('aria-modal') }; });
    t(`${w}: the case opens under its row, as part of the page`, inplace.under && inplace.role !== 'dialog' && inplace.modal !== 'true', JSON.stringify(inplace));
    t(`${w}: no dialog on screen with the case open in place`, (await dialogs(p)).length === 0, (await dialogs(p)).join(','));
    const tool = p.locator('#pb-dr-tool:visible, [data-tool-url]:visible').first();
    if (await tool.isVisible().catch(() => false)) {
      await tool.click(); await p.waitForTimeout(1200);
      const d = await dialogs(p); t(`${w}: its tool opens as the one dialog`, d.length === 1, d.join(','));
      await p.keyboard.press('Escape'); await p.waitForTimeout(500);
    } else t(`${w}: the case has a tool to open`, false);
    const work = p.locator('[data-work]:visible').first();
    if (await work.isVisible().catch(() => false)) {
      await work.click(); await p.waitForTimeout(800);
      const dr = await p.evaluate(() => { const c = document.querySelector('.pb-case'); return { role: c.getAttribute('role'), modal: c.getAttribute('aria-modal'), inDrawer: !c.closest('.ps-open') }; });
      t(`${w}: Work on it carries the case to the drawer, a dialog again`, dr.inDrawer && dr.role === 'dialog' && dr.modal === 'true', JSON.stringify(dr));
    }
    t(`${w}: no script error`, !errs.length, errs[0]);
    await c.close();
  }
  await b.close(); console.log(`\n${ok} passed, ${bad} failed`); process.exit(bad ? 1 : 0);
})();
