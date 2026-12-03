// The Design review panel at 1280 and 390 (screens for the ticket and the design rules' own reading of it):
//   node tools/design-gate-tests/look.mjs <page.html> <out-prefix>
import { chromium } from 'playwright';
import { readInPage, PALETTE, TYPE_MIN, CONTRAST } from '/home/user/tv-look/tools/page-audit/design-rules.mjs';
const [file, out] = process.argv.slice(2);
const b = await chromium.launch();
for (const [size, w] of [['desktop', 1280], ['phone', 390]]) {
  const p = await b.newPage({ viewport: { width: w, height: 900 }, deviceScaleFactor: 1 });
  await p.goto('file://' + file); await p.waitForTimeout(300);
  const sec = p.locator('h4.wqp-h', { hasText: 'Design review' }); await sec.scrollIntoViewIfNeeded();
  const d = await p.evaluate(readInPage, { phone: size === 'phone', admin: true, palette: PALETTE, typeMin: TYPE_MIN, contrast: CONTRAST });
  const scroll = await p.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
  console.log(size, JSON.stringify({ scroll, emoji: d.emoji, contrast: d.contrast, type: d.type, tables: d.tables, folds: d.folds, eg: d.eg }));
  const box = await sec.boundingBox(); await p.screenshot({ path: `${out}-${w}.png`, clip: { x: 0, y: Math.max(0, box.y - 20), width: w, height: 520 } });
  await p.close();
}
await b.close();
