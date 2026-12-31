// tools/page-audit/ba-screens.mjs — the before-and-after screens a release shows on its card and its ticket (the Work-queue
// ticket "Design before build, with the specialists", queue move 25, part d). From the before-and-after check's own
// screenshots (beforeafter.mjs capture --shots, full page at 1280 and 390), the pages the release draws, the Done-when
// checks' pages first, at most MAX_PAGES, one account each (the Executive on admin pages, the Member advocate on member
// pages, signed out on public ones), both sizes, before and after: each cut to its top CUT px and saved small as JPEG under
// <out>/<release>/ (ba-shots/screens: the run's sealed artifact, ba-after-<release>), listed in the verdict file as "screens".
// They are taken signed in and the repository is public, so they are never written into the tree (sm-beforeafter-screens,
// support move 1252): ba_public.py turns the list into a count before the verdict is committed, and
// tools/beforeafter-screens-tests/test_no_committed_screens.py fails on any workflow that commits a screen. Read only: it
// never opens the site.
//
//   node tools/page-audit/ba-screens.mjs --release N --expected ba-expected.json --before before/ba-shots/before \
//        --after ba-shots/after --verdict site-audit/results/beforeafter/N.json [--out ba-shots/screens]
import { chromium } from 'playwright';
import { readFileSync, writeFileSync, existsSync, mkdirSync, readdirSync, rmSync, statSync } from 'node:fs';
import path from 'node:path';

export const MAX_PAGES = 3, KEEP = 40, CUT = 1800, QUALITY = 55;
export const SIZES = { desktop: { width: 1280, scale: 0.5 }, phone: { width: 390, scale: 1 } };
const kindOf = u => u.startsWith('/admin') ? 'admin' : (/^\/(user\/|business\/|dashboard\.php)/.test(u) ? 'member' : 'public');
export const whoFor = u => ({ admin: 'executive', member: 'member', public: 'guest' })[kindOf(u)];
export const shotName = (who, url, size) => `${who}-${url.replace(/[^a-z0-9]+/gi, '_').slice(0, 80)}-${size}.png`;   // as page-check.mjs names them (allSizes)
export const slug = u => (u.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'home').slice(0, 60);

/** The pages to show: the Done-when checks' pages, then what the release draws, then its expected pages; at most MAX_PAGES. */
export function pick(exp) {
  const dw = (exp.done_when || []).map(c => c.page);
  return [...new Set([...dw, ...(exp.drawn || []), ...(exp.pages || [])])].filter(u => u !== '/' || !(exp.drawn || []).some(x => x !== '/')).slice(0, MAX_PAGES);
}

async function shrink(page, src, dst, size) {
  const { width, scale } = SIZES[size];
  const b64 = readFileSync(src).toString('base64');
  await page.setViewportSize({ width: Math.round(width * scale), height: Math.round(CUT * scale) });
  await page.setContent(`<html><body style="margin:0;background:#fff"><img id=i style="display:block;width:${Math.round(width * scale)}px" src="data:image/png;base64,${b64}"></body></html>`);
  await page.waitForFunction(() => document.getElementById('i').complete);
  const h = await page.evaluate(() => document.getElementById('i').getBoundingClientRect().height);
  await page.screenshot({ path: dst, type: 'jpeg', quality: QUALITY, clip: { x: 0, y: 0, width: Math.round(width * scale), height: Math.max(1, Math.min(Math.round(CUT * scale), Math.round(h))) } });
}

export async function screens({ release, exp, before, after, out }) {
  const dir = path.join(out, String(release)); rmSync(dir, { recursive: true, force: true }); mkdirSync(dir, { recursive: true });
  const browser = await chromium.launch(); const page = await browser.newPage(); const list = [];
  try {
    for (const url of pick(exp)) for (const size of ['desktop', 'phone']) {
      const who = whoFor(url); const name = shotName(who, url, size); const row = { page: url, size: size === 'phone' ? 390 : 1280, who, before: '', after: '' };
      for (const [k, d] of [['before', before], ['after', after]]) {
        const src = d && path.join(d, name); if (!src || !existsSync(src)) continue;
        const dst = path.join(dir, `${slug(url)}-${row.size}-${k}.jpg`); await shrink(page, src, dst, size); row[k] = dst.split(path.sep).join('/');
      }
      if (row.before || row.after) list.push(row);
    }
  } finally { await browser.close(); }
  // only the newest KEEP releases' screens stay in the out folder
  const rels = existsSync(out) ? readdirSync(out).filter(x => /^\d+$/.test(x) && statSync(path.join(out, x)).isDirectory()).sort((a, b) => +b - +a) : [];
  for (const old of rels.slice(KEEP)) rmSync(path.join(out, old), { recursive: true, force: true });
  return list;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const arg = (k, d = '') => { const i = process.argv.indexOf('--' + k); return i > 0 ? process.argv[i + 1] : d; };
  const release = arg('release'); if (!/^\d{1,7}$/.test(release)) { console.log('usage: ba-screens.mjs --release N --expected e.json --before dir --after dir --verdict v.json [--out dir]'); process.exit(2); }
  const exp = existsSync(arg('expected')) ? JSON.parse(readFileSync(arg('expected'), 'utf8')) : {};
  const list = await screens({ release, exp, before: arg('before'), after: arg('after'), out: arg('out', 'ba-shots/screens') });
  const vf = arg('verdict'); if (vf && existsSync(vf)) { const v = JSON.parse(readFileSync(vf, 'utf8')); v.screens = list; writeFileSync(vf, JSON.stringify(v, null, 1) + '\n'); }
  console.log(`${list.length} screens for release #${release}: ${list.map(x => x.page + ' ' + x.size).join(', ')}`);
}
