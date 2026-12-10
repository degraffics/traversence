#!/usr/bin/env node
// tools/pm-task/mockup_shot.mjs — a mockup call's renderer (#628 R4, help plan G4; DesignGate, decisions/0180 §8, CLAUDE.md R7, R17).
// The UI/UX designer's call (TaskCall 'mockup') draws the change as one HTML file and renders it here at the two widths the design
// gate names, 1280 and 390, as PNGs; at 390 a sideways scroll fails it (R17). It can also take the live page signed out at both widths,
// as the "before" the mockup is drawn against (public pages only: an admin page is drawn from its code, never signed in here).
//
//   node tools/pm-task/mockup_shot.mjs --html design/mockups/81/<call>.html --out design/mockups/81/<call>   → <call>-1280.png, <call>-390.png
//   node tools/pm-task/mockup_shot.mjs --live /faq.php --out design/mockups/81/live                         → live-1280.png, live-390.png
//
// Exit 0 when both images were written and 390 has no sideways scroll; 1 otherwise, with the reason on stderr. Reads no private data.
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

export const WIDTHS = [[1280, 800], [390, 844]];
export const SITE = process.env.SITE || 'https://traversence.com';

export function args(argv) {
  const a = {};
  for (let i = 0; i < argv.length; i++) if (argv[i].startsWith('--')) a[argv[i].slice(2)] = argv[i + 1] && !argv[i + 1].startsWith('--') ? argv[++i] : true;
  return a;
}

/** The page to open: a local HTML file, or a public path on the live site (never /admin, /user or /business: signed out only). */
export function target(a) {
  if (a.html) return pathToFileURL(resolve(String(a.html))).href;
  const p = String(a.live || '');
  if (!/^\/[\w./-]*$/.test(p)) throw new Error('--live takes a site path such as /faq.php');
  if (/^\/(admin|user|business|api)(\/|$)/.test(p)) throw new Error('--live is for public pages: an admin or member page is drawn from its code');
  return SITE + p;
}

async function main() {
  const a = args(process.argv.slice(2));
  if (!a.out || (!a.html && !a.live)) { console.error('Usage: --html <file> | --live <path>, and --out <prefix>'); process.exit(1); }
  const url = target(a); const out = String(a.out); mkdirSync(dirname(resolve(out + '-x')), { recursive: true });
  const browser = await chromium.launch();
  let bad = '';
  try {
    for (const [w, h] of WIDTHS) {
      const page = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
      await page.goto(url, { waitUntil: 'load', timeout: 30000 });
      await page.waitForTimeout(300);
      const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      if (w === 390 && over > 1) bad = `sideways scroll at 390: the page is ${over}px wider than the screen (R17)`;
      await page.screenshot({ path: `${out}-${w}.png`, fullPage: true });
      console.log(`${out}-${w}.png`);
      await page.close();
    }
  } finally { await browser.close(); }
  if (bad) { console.error(bad); process.exit(1); }
}

if (import.meta.url === pathToFileURL(process.argv[1] || '').href) main().catch((e) => { console.error(String(e.message || e)); process.exit(1); });
