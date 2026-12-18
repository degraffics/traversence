// tools/design-tests/palette-third-party.mjs — #2192: the release check's brand-colour rule read Leaflet's own colours on /directory/
// (#0078a8, #333333, #dddddd: its attribution link, text and control borders) as the page's "new colours" and withdrew #2110 r3
// twice (#764, #767). A third-party widget's elements, on a page that loads its stylesheet (design-rules.mjs THIRD_PARTY), aren't
// counted; the same colours anywhere else still are.
//   node tools/design-tests/palette-third-party.mjs [path to design-rules.mjs]   (Playwright's Chromium; no network)
// It fails on today's design-rules.mjs (no THIRD_PARTY) and passes on #2192's.
import { createRequire } from 'node:module';
const { chromium } = createRequire(import.meta.url)('playwright');   // as the .cjs design tests load it (NODE_PATH or a local install)
import { pathToFileURL } from 'node:url';
import path from 'node:path';

const rules = path.resolve(process.argv[2] || new URL('../page-audit/design-rules.mjs', import.meta.url).pathname);
const { designReadings } = await import(pathToFileURL(rules).href);
let n = 0, fails = 0;
const ok = (c, what, got) => { n++; if (!c) fails++; console.log((c ? '  ok  ' : 'FAIL  ') + what + (c || got === undefined ? '' : ' (got ' + JSON.stringify(got) + ')')); };

const map = `<div class="leaflet-container" style="width:300px;height:120px;background:#ffffff">
  <div class="leaflet-control-container"><div class="leaflet-control-attribution" style="color:#333333;border:1px solid #dddddd;background:#ffffff">
  <a href="#" style="color:#0078a8">Leaflet</a> © OpenStreetMap</div></div></div>`;
const page = (link, extra = '') => `<!doctype html><html><head>${link ? '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">' : ''}</head>
  <body style="background:#ffffff;color:#231d17"><main><p>Directory</p>${map}${extra}</main></body></html>`;

const browser = await chromium.launch();
try {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  await ctx.route('**/*', r => r.abort());   // nothing leaves this machine: the stylesheet's address is what counts
  const read = async (html) => { const p = await ctx.newPage(); await p.setContent(html); const d = await designReadings(p, 'desktop', '/directory/'); await p.close(); return d.palette || []; };
  const leafy = ['#0078a8', '#333333', '#dddddd'];
  const a = await read(page(true));
  ok(!leafy.some(c => a.includes(c)), 'Leaflet\'s own colours inside its widget, on a page that loads leaflet.css, aren\'t new colours', a);
  const b = await read(page(false));
  ok(leafy.every(c => b.includes(c)), '… the same widget on a page that doesn\'t load leaflet.css is read as before', b);
  const c = await read(page(true, '<p style="color:#0078a8">Our own blue text</p>'));
  ok(c.includes('#0078a8'), '… and the same colour on the page\'s own element still counts', c);
} finally { await browser.close(); }
console.log(`\n${n} checks, ${fails} failed`);
process.exit(fails ? 1 : 0);
