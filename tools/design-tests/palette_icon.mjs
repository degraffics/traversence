// tools/design-tests/palette_icon.mjs — #2187: the audit flagged the brand's icon colour #b45309 (decisions/0138 §1) as off-palette
// on /admin/config/branding. It is in design-rules.mjs PALETTE now; a colour that isn't the brand's still counts.
//   node tools/design-tests/palette_icon.mjs [path to design-rules.mjs]   (Playwright's Chromium; no network)
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.url)('playwright');
import { pathToFileURL } from 'node:url';
import path from 'node:path';

const rules = path.resolve(process.argv[2] || new URL('../page-audit/design-rules.mjs', import.meta.url).pathname);
const { designReadings, PALETTE } = await import(pathToFileURL(rules).href);
let n = 0, fails = 0;
const ok = (c, what, got) => { n++; if (!c) fails++; console.log((c ? '  ok  ' : 'FAIL  ') + what + (c || got === undefined ? '' : ' (got ' + JSON.stringify(got) + ')')); };
ok(PALETTE.includes('#b45309'), 'PALETTE lists #b45309');
const page = x => `<!doctype html><html><body style="background:#ffffff;color:#231d17"><main><p>Branding</p>${x}</main></body></html>`;
const browser = await chromium.launch();
try {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const read = async html => { const p = await ctx.newPage(); await p.setContent(html); const d = await designReadings(p, 'desktop', '/admin/config/branding'); await p.close(); return d.palette || []; };
  const a = await read(page('<svg width="20" height="20"><rect width="20" height="20" fill="#b45309"/></svg><p style="color:#b45309">icon colour</p>'));
  ok(!a.includes('#b45309'), 'the icon colour isn\'t an off-palette finding', a);
  const b = await read(page('<p style="color:#12ab34">not the brand</p>'));
  ok(b.includes('#12ab34'), 'a real off-palette colour still is', b);
} finally { await browser.close(); }
console.log(`\n${n} checks, ${fails} failed`);
process.exit(fails ? 1 : 0);
