// tools/page-audit/design-rules.mjs — the design rules as code, read by every look (the Work-queue ticket "Design before
// build, with the specialists", queue move 25, part b; Jason, 2026-12-03, through the CEO; the Editor's mechanical checks,
// move 27). pageCheck() (page-check.mjs) takes these readings on every page it opens, so Site health's rendered check
// (rendered.mjs) and the before-and-after check (beforeafter.mjs) read the same rules. Nothing here changes the site.
//
// The rules already measured by page-check.mjs stay there: 390 no sideways scroll, cards 3px from the edge, no browser
// dialogs. The ones added here, each with where it is set:
//   emoji     brand flat icons, never emoji (CLAUDE.md R17; decisions/0058 §11)
//   palette   colours from the brand's palette (design/css-theme-brand.md; brand.md §4): the page's own :root tokens and
//             the palette's named colours, their tints (alpha) included
//   tables    an admin list through the one table component, tv_table() / .ak-list (design/table-standard.md §1)
//   folds     a long section folds (decisions/0129, CLAUDE.md R15 "sections fold")
//   contrast  text at least 4.5:1, large text 3:1 (design/css-theme-brand.md: "guarantee a minimum 4.5:1 contrast")
//   type      text no smaller than TYPE_MIN px (the design reference's smallest, design/control-board-layout-reference.html)
//   reading   plain words on public pages: the reading level of a page's prose (the Editor, queue move 27)
// TYPE_MIN and READING_MAX aren't set by a decision yet: they're this ticket's "Suggest a change to 0058 §11" (recorded
// on the ticket), and the look blocks only on what a release makes worse, so they never block a page as it stands today.
export const TYPE_MIN = 11;        // px
export const READING_MAX = 8;      // US school grade (Flesch–Kincaid): above it, and worse by more than one grade, blocks
export const READING_WORDS = 80;   // fewer words of prose than this: too little to read a level from
export const CONTRAST = { body: 4.5, large: 3 };

export const DESIGN_STANDARDS = {
  emoji: 'Brand icons, never emoji (0058 §11)', palette: 'Colours from the brand palette (css-theme-brand.md)',
  tables: 'Admin lists through the one table component (table-standard.md)', folds: 'Long sections fold (0129)',
  contrast: 'Text contrast 4.5:1, large text 3:1 (css-theme-brand.md)', type: `Text at least ${TYPE_MIN}px`,
  reading: `Plain words: reading level grade ${READING_MAX} or below on public pages (the Editor)`,
};

/** #2192 (the CEO, 2026-12-18; #2110 r3's #764 and #767 withdrawn on /directory/'s map): a third-party widget's own colours, drawn by its
 *  own stylesheet, aren't the page's. [the stylesheet a page loads (its address), the widget's elements]: an off-palette colour inside
 *  that widget, on a page that loads that stylesheet, isn't counted. Leaflet's come from cdnjs (js/map-view.js), cross-origin, so its
 *  rules can't be read: the widget's own class stands for them. */
export const THIRD_PARTY = [
  ['leaflet(\\.min)?\\.css', '.leaflet-container, .leaflet-control-container'],
  ['MarkerCluster(\\.Default)?\\.css', '.marker-cluster'],
];

/** The brand palette's named colours (design/css-theme-brand.md, with the note of 2026-11-19), plus white and black; #b45309 is the icons' colour (decisions/0138 §1, #2187). */
export const PALETTE = ['#a62b2b', '#8f5600', '#92bea5', '#c85a17', '#efe3c8', '#3e2b1f', '#231d17', '#e6d8b5', '#d8c79d', '#e4dcc5',
  '#ede6d5', '#f6f1e4', '#2a1d14', '#7a6a52', '#7d6b8d', '#3b5a6b', '#6b7f62', '#8c3a23', '#b45309', '#ffffff', '#000000'];

/** The readings on one loaded page (run inside the browser by pageCheck). */
export function readInPage(arg) {
  const { phone, admin, palette, typeMin, contrast, third = [] } = arg;
  // #2192: the third-party widgets this page loads the stylesheet of (THIRD_PARTY); their own elements' colours aren't the page's
  const hrefs = [...document.querySelectorAll('link[rel~="stylesheet"][href]')].map(l => l.getAttribute('href') || '');
  const widgets = third.filter(([css]) => hrefs.some(h => new RegExp(css, 'i').test(h))).map(([, sel]) => sel).join(', ');
  const theirs = el => !!widgets && !!el.closest(widgets);
  const vis = el => { if (el.checkVisibility && !el.checkVisibility({ contentVisibilityAuto: true, opacityProperty: true, visibilityProperty: true })) return false; const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && !el.closest('[hidden], details:not([open]) > :not(summary)'); };
  const out = { emoji: 0, tables: 0, folds: 0, contrast: 0, type: 0, palette: [], prose: '', eg: {} };
  const eg = (k, s) => { (out.eg[k] = out.eg[k] || []).length < 3 && out.eg[k].push(String(s).replace(/\s+/g, ' ').slice(0, 200)); };
  // colours as [r, g, b, a]: the browser parses any CSS colour (a token's value included)
  const probe = document.createElement('i'); probe.style.display = 'none'; document.body.appendChild(probe);
  const rgba = c => { const m = String(c).match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[\s,/]+/).filter(Boolean).map(parseFloat); return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1]; };
  const parse = c => { probe.style.color = ''; probe.style.color = c; return probe.style.color ? rgba(getComputedStyle(probe).color) : null; };
  const brand = []; for (const c of palette) { const x = parse(c); if (x) brand.push(x); }
  for (const sh of document.styleSheets) { let rules; try { rules = sh.cssRules; } catch { continue; }   // the page's own tokens (:root custom properties)
    for (const r of rules || []) if (r.selectorText && /(^|,)\s*(:root|html)\s*(,|$)/.test(r.selectorText)) for (const n of r.style) if (n.startsWith('--')) { const x = parse(r.style.getPropertyValue(n).trim()); if (x && x[3] > 0) brand.push(x); } }
  probe.remove();
  const near = (x, y) => Math.abs(x[0] - y[0]) + Math.abs(x[1] - y[1]) + Math.abs(x[2] - y[2]) <= 12;
  const hex = x => '#' + x.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join('');
  const off = new Set();
  const lum = x => { const f = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(x[0]) + 0.7152 * f(x[1]) + 0.0722 * f(x[2]); };
  const over = (top, under) => { const a = top[3]; return [top[0] * a + under[0] * (1 - a), top[1] * a + under[1] * (1 - a), top[2] * a + under[2] * (1 - a), 1]; };
  // the colour behind an element: its ancestors' backgrounds laid over each other; null under a picture or a gradient (unknown)
  const behind = el => { const stack = []; for (let a = el; a && a.nodeType === 1; a = a.parentElement) { const s = getComputedStyle(a); if (s.backgroundImage && s.backgroundImage !== 'none') return null; const c = rgba(s.backgroundColor); if (c && c[3] > 0) { stack.push(c); if (c[3] >= 1) break; } }
    let base = [255, 255, 255, 1]; for (let i = stack.length - 1; i >= 0; i--) base = over(stack[i], base); return base; };
  const EMOJI = /\p{Emoji_Presentation}|\p{Extended_Pictographic}️/u;
  const seenText = new Set();
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    const t = n.nodeValue.trim(); const el = n.parentElement; if (!t || !el || seenText.has(el)) continue;
    if (/^(SCRIPT|STYLE|NOSCRIPT|TEMPLATE|OPTION)$/.test(el.tagName) || !vis(el)) continue;
    seenText.add(el); const s = getComputedStyle(el); const px = parseFloat(s.fontSize) || 16;
    if (px < typeMin - 0.01 && !el.closest('sup, sub')) { out.type++; eg('type', `${px}px: ${t.slice(0, 60)}`); }
    if (EMOJI.test(t) && el.closest('a, button, summary, label, h1, h2, h3, h4, h5, h6, th, [role="button"], [role="tab"], [role="menuitem"]')) { out.emoji++; eg('emoji', t.slice(0, 60)); }
    const fg = rgba(s.color); if (fg && !el.closest('button:disabled, [aria-disabled="true"], input:disabled')) {
      const bg = behind(el); if (bg) { const c = over(fg, bg); const L1 = lum(c), L2 = lum(bg); const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
        const large = px >= 24 || (px >= 18.66 && (parseInt(s.fontWeight, 10) || 400) >= 700);
        if (ratio < (large ? contrast.large : contrast.body) - 0.005) { out.contrast++; eg('contrast', `${ratio.toFixed(2)}:1 ${hex(c)} on ${hex(bg)}: ${t.slice(0, 50)}`); } }
      if (fg[3] > 0 && !brand.some(b => near(fg, b)) && !theirs(el)) off.add(hex(fg)); }
  }
  for (const el of document.querySelectorAll('body *')) {   // backgrounds and edges of what's drawn
    if (!vis(el) || theirs(el)) continue; const s = getComputedStyle(el);
    const bg = rgba(s.backgroundColor); if (bg && bg[3] > 0 && !brand.some(b => near(bg, b))) off.add(hex(bg));
    if (parseFloat(s.borderTopWidth) > 0 && s.borderTopStyle !== 'none') { const bc = rgba(s.borderTopColor); if (bc && bc[3] > 0 && !brand.some(b => near(bc, b))) off.add(hex(bc)); }
  }
  out.palette = [...off].sort().slice(0, 60);
  if (admin) for (const tb of document.querySelectorAll('table')) if (vis(tb) && !tb.closest('.ak-list, [data-ak-table]') && tb.querySelector('tr')) { out.tables++; eg('tables', tb.outerHTML.slice(0, 160)); }
  if (phone) for (const sec of document.querySelectorAll('main section, main .ak-card, main article.sec, main [data-section]')) {
    if (!vis(sec) || sec.parentElement.closest('main section, main .ak-card, main article.sec, main [data-section]')) continue;
    if (sec.getBoundingClientRect().height <= window.innerHeight * 2) continue;
    if (sec.closest('details') || sec.matches('[data-fold], [data-tv-fold]') || sec.querySelector(':scope > details, :scope > summary, :scope > header [aria-expanded], :scope > [aria-expanded], :scope > h2 [aria-expanded], [data-fold], [data-tv-fold]')) continue;
    out.folds++; eg('folds', (sec.querySelector('h2, h3')?.innerText || sec.className || sec.tagName).slice(0, 80));
  }
  if (!admin) {   // the page's prose (a record's values are data, not this page's words: the Editor reads the page's own text)
    const ps = [...document.querySelectorAll('main p, main li, main dd, main blockquote')].filter(el => vis(el) && !el.closest('nav, header, footer, form, table, .card, [class*="-card"], [data-id]'));
    out.prose = ps.map(el => (el.innerText || '').trim()).filter(x => x.split(/\s+/).length >= 4).join('\n').slice(0, 6000);
  }
  return out;
}

/** Syllables in one English word (a counting rule of thumb, good enough for a level). */
export function syllables(w) {
  w = w.toLowerCase().replace(/[^a-z]/g, ''); if (!w) return 0; if (w.length <= 3) return 1;
  w = w.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '').replace(/^y/, '');
  const m = w.match(/[aeiouy]{1,2}/g); return Math.max(1, m ? m.length : 1);
}

/** The Flesch–Kincaid grade of a text, and its words: {grade, words}; grade null under READING_WORDS words. */
export function readingLevel(text) {
  const t = String(text || '').replace(/https?:\/\/\S+/g, ' ');
  const words = (t.match(/[A-Za-z][A-Za-z'’-]*/g) || []);
  const sentences = Math.max(1, (t.match(/[.!?]+(\s|$)|\n+/g) || []).length);
  if (words.length < READING_WORDS) return { grade: null, words: words.length };
  const syl = words.reduce((n, w) => n + syllables(w), 0);
  const grade = 0.39 * (words.length / sentences) + 11.8 * (syl / words.length) - 15.59;
  return { grade: Math.round(grade * 10) / 10, words: words.length };
}

/** The design readings for one page view: what pageCheck keeps as f.design. */
export async function designReadings(page, size, url) {
  const admin = /^\/admin(\/|\.|$)/.test(url);
  // #2035 r3b: release #610 was blocked for "1 more" non-standard table because its before look read the Work queue while a section's
  // rows were still loading (aria-busy) and its after look read them loaded: the readings wait for a page's lazy parts to settle (15 s at most)
  // (a closed section's rows stay busy until it opens: only what is shown is waited for)
  await page.waitForFunction(() => ![...document.querySelectorAll('[aria-busy="true"]')].some(el => !el.closest('details:not([open])')), null, { timeout: 15000 }).catch(() => {});
  const d = await page.evaluate(readInPage, { phone: size === 'phone', admin, palette: PALETTE, typeMin: TYPE_MIN, contrast: CONTRAST, third: THIRD_PARTY });
  const r = readingLevel(d.prose); delete d.prose;
  return { ...d, grade: r.grade, words: r.words };
}

/**
 * What a release made worse under the design rules on one view: [{k, what, before, after}]. b: the first before look,
 * bb: the second (what differs between the two moves on its own and never counts), f: the look after. A view without
 * design readings before (a look taken before this rule) is never judged on them.
 */
export function designWorse(b, bb, f) {
  const B = b?.design, BB = (bb || b)?.design, F = f?.design; if (!B || !F) return [];
  const out = [];
  for (const k of ['emoji', 'tables', 'folds', 'contrast', 'type']) {
    const n0 = B[k] || 0, n1 = F[k] || 0;
    // ev (#1123, cause not page): what the finding leaves to trace it by; an emoji is traced by its own characters
    const ev = k === 'emoji' ? [...new Set((F.eg?.emoji || []).flatMap(t => t.match(/\p{Extended_Pictographic}/gu) || []))].map(v => ({ k: 'text', v })) : [];
    if (n1 > n0 && (!BB || (BB[k] || 0) === n0)) out.push({ k, what: `${DESIGN_STANDARDS[k]}: ${n1 - n0} more` + (F.eg?.[k] ? ': ' + F.eg[k].slice(0, 2).join('; ') : ''), before: n0, after: n1, ev });
  }
  const p0 = new Set([...(B.palette || []), ...((BB && BB.palette) || [])]); const pNew = (F.palette || []).filter(c => !p0.has(c));
  if (pNew.length) out.push({ k: 'palette', what: `${DESIGN_STANDARDS.palette}: new colour${pNew.length > 1 ? 's' : ''} ${pNew.slice(0, 4).join(', ')}`, before: (B.palette || []).length, after: (F.palette || []).length, ev: pNew.slice(0, 8).map(v => ({ k: 'colour', v })) });
  const g0 = B.grade, g1 = F.grade;
  if (g1 != null && g1 > READING_MAX && (g0 == null || g1 > g0 + 1) && !(BB && BB.grade != null && g0 != null && Math.abs(BB.grade - g0) > 1))
    out.push({ k: 'reading', what: `${DESIGN_STANDARDS.reading}: grade ${g1}` + (g0 != null ? ` (was ${g0})` : ''), before: g0 ?? '', after: g1 });
  return out;
}

/** Site health's reading (rendered.mjs): what this view misses today, [[key, detail]]. */
export function designMisses(f) {
  const d = f?.design; if (!d) return [];
  const out = [];
  for (const k of ['emoji', 'tables', 'folds', 'contrast', 'type']) if (d[k]) out.push([k, d[k] + (d.eg?.[k] ? ' e.g. ' + d.eg[k][0] : '')]);
  if ((d.palette || []).length) out.push(['palette', d.palette.slice(0, 4).join(', ')]);
  if (d.grade != null && d.grade > READING_MAX) out.push(['reading', 'grade ' + d.grade]);
  return out;
}
