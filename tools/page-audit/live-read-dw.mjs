// tools/page-audit/live-read-dw.mjs (#2067 r2j): how a verify's live read reads one page its ticket's Done when names. live-read.mjs
// READ 'verify' uses it; tools/verify-reads-tests/live-read-dw.test.mjs checks it on a local page. A page it can't read says why
// (read false), never throws: "not read" is the machinery's, never the ticket's failure.
import { writeFileSync } from 'node:fs';

// what a page shows a reader: its text, then its buttons' and links' names (an icon button has only its title or aria-label)
export const look = () => {
  const name = (el) => (el.innerText || el.getAttribute('title') || el.getAttribute('aria-label') || el.value || '').trim().replace(/\s+/g, ' ').slice(0, 80);
  const ctl = [...document.querySelectorAll('button, [role=button], input[type=submit], input[type=button], a[title], a[aria-label]')].map((el) => [name(el), el.getAttribute('title') || el.getAttribute('aria-label') || '', el.disabled ? 'greyed' : ''].filter(Boolean).join(' · ')).filter(Boolean);
  return { url: location.pathname + location.search, title: document.title, text: document.body ? document.body.innerText : '', controls: [...new Set(ctl)].slice(0, 400),
    links: [...document.querySelectorAll('a[href]')].map((a) => [a.textContent.trim().replace(/\s+/g, ' ').slice(0, 80), a.getAttribute('href')]).filter((x) => x[1].startsWith('/admin/')),
    wide: document.documentElement.scrollWidth <= window.innerWidth + 1,
    // #2263 r5f2: the numbers behind `wide`, the elements that stick out past the right edge, and computed font sizes (body, and the
    // smallest and the ticket number's own when the page has one), so a width or font-size Done-when is read, not guessed
    scrollW: document.documentElement.scrollWidth, viewW: window.innerWidth,
    sticksOut: [...document.querySelectorAll('body *')].filter((el) => el.getBoundingClientRect().right > window.innerWidth + 1 && el.getBoundingClientRect().width > 0).slice(0, 8)
      .map((el) => `${el.tagName.toLowerCase()}${el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).join('.') : ''} right ${Math.round(el.getBoundingClientRect().right)}`),
    // #2263 r5f3 (Jason's phone screenshot): the layout facts a width check needs. main = the widest of the page's own block (.st-t, else the
    // first <main>); share = its width / the window; beside = the visible elements next to it on its row (a rail or an empty column);
    // chain = each ancestor's width, display and grid columns (so a two-column wrapper is found, not guessed); cut = text drawn with an
    // ellipsis or clipped (its scrollWidth wider than what shows), the ticket number and the subject among them
    layout: (() => {
      const m = document.querySelector('.st-t') || document.querySelector('main') || document.body; const r = m.getBoundingClientRect(); const vw = window.innerWidth;
      const chain = []; for (let e = m; e && e !== document.documentElement; e = e.parentElement) { const c = getComputedStyle(e); chain.push(`${e.tagName.toLowerCase()}${e.id ? '#' + e.id : ''}${typeof e.className === 'string' && e.className.trim() ? '.' + e.className.trim().split(/\s+/).slice(0, 3).join('.') : ''} ${Math.round(e.getBoundingClientRect().width)}px ${c.display}${c.display.includes('grid') ? ' cols ' + c.gridTemplateColumns : ''}${c.display.includes('flex') ? ' ' + c.flexDirection : ''}`); }
      const beside = [...document.querySelectorAll('body *')].filter((e) => { const b = e.getBoundingClientRect(); return b.width > 20 && b.height > 20 && b.left >= r.right - 1 && b.top < r.bottom && b.bottom > r.top && getComputedStyle(e).visibility !== 'hidden'; }).slice(0, 6).map((e) => `${e.tagName.toLowerCase()}${typeof e.className === 'string' && e.className.trim() ? '.' + e.className.trim().split(/\s+/)[0] : ''} left ${Math.round(e.getBoundingClientRect().left)}`);
      const cut = [...document.querySelectorAll('body *')].filter((e) => e.children.length === 0 && e.clientWidth > 0 && e.scrollWidth > e.clientWidth + 1 && /ellipsis/.test(getComputedStyle(e).textOverflow)).slice(0, 8).map((e) => (e.textContent || '').trim().slice(0, 40));
      const numCut = [...document.querySelectorAll('.st-mh b, .st-sj .t')].filter((e) => e.offsetParent !== null && (e.scrollWidth > e.clientWidth + 1 || /ellipsis/.test(getComputedStyle(e).textOverflow) && e.scrollWidth > e.clientWidth)).map((e) => (e.textContent || '').trim().slice(0, 40));
      return { st: !!document.querySelector('.st-t'), numCut, mainLeft: Math.round(r.left), mainWidth: Math.round(r.width), share: +(r.width / vw).toFixed(2), beside, chain: chain.slice(0, 8), cut };
    })(),
    fonts: { body: document.body ? getComputedStyle(document.body).fontSize : '',
      ticketNumber: (() => { const el = [...document.querySelectorAll('h1, h2, h3, a, span, strong, td, dd, div')].find((e) => e.children.length === 0 && /^TRV-\d{8}-\d+$/.test((e.textContent || '').trim())); return el ? getComputedStyle(el).fontSize : ''; })() } };
};
// #2263 B3: a page read in its item's condition keeps its query (?ticket=2), so its files are named by it too
export const fileOf = (path, w) => `dw${path.replace(/#.*$/, '').replace(/\//g, '-')}-${w}`.replace(/[^A-Za-z0-9._-]+/g, '_');
// #2263 B3: a Done-when item's selector checks, evaluated in the page (support_verify.py item_plan): [{key, sel, op, n, words, all}] ->
// [{key, ok: true|false|null, count, saw, why}]. ok null: it couldn't be read (no such element, not a selector), never a pass.
export const evalChecks = (checks) => {
  const txt = (e) => (e.innerText || e.textContent || '').trim().replace(/\s+/g, ' ');
  const CTL = 'button, input, select, textarea, [role=button]';
  const off = (e) => !!e.disabled || e.getAttribute('aria-disabled') === 'true';
  return (checks || []).map((c) => {
    let els;
    try { els = [...document.querySelectorAll(c.sel)]; } catch (e) { return { key: c.key, ok: null, count: 0, why: `${c.sel} is not a selector the browser takes` }; }
    const n = els.length; const base = { key: c.key, count: n };
    if (!n) return { ...base, ok: null, why: `no ${c.sel} on the page` };
    const lw = String(c.words || '').toLowerCase();
    if (c.op === 'exists') return { ...base, ok: true, saw: `${n} found` };
    if (c.op === 'count') {
      const e = els[0]; const li = e.querySelectorAll('li').length; const got = n > 1 ? n : (li || e.children.length);
      return { ...base, ok: got === c.n, saw: `${got} found`, why: got === c.n ? `${got} found` : `${got} found, not ${c.n}` };
    }
    if (c.op === 'has') {
      const hit = els.filter((e) => txt(e).toLowerCase().includes(lw));
      const ok = c.all ? hit.length === n : hit.length > 0;
      return { ...base, ok, saw: txt(hit[0] || els[0]).slice(0, 80), why: ok ? `"${c.words}" in ${c.sel}` : `${c.sel} reads "${txt(els.find((e) => !hit.includes(e)) || els[0]).slice(0, 80)}"` };
    }
    if (c.op === 'begins' || c.op === 'lacks') {
      const shown = els.filter((e) => txt(e));
      if (!shown.length) return { ...base, ok: null, why: `every ${c.sel} on the page is empty (${n} found): nothing to check in this condition` };
      const badEl = shown.find((e) => (c.op === 'begins' ? !txt(e).toLowerCase().startsWith(lw) : txt(e).toLowerCase().includes(lw)));
      return { ...base, count: shown.length, ok: !badEl, saw: txt(badEl || shown[0]).slice(0, 80), why: badEl ? `one reads "${txt(badEl).slice(0, 80)}"` : `${shown.length} with text, each ${c.op === 'begins' ? 'begins' : 'without'} "${c.words}"` };
    }
    if (c.op === 'disabled' || c.op === 'enabled' || c.op === 'title') {
      const ctl = els.flatMap((e) => (e.matches(CTL) ? [e] : [...e.querySelectorAll(CTL)]));
      if (!ctl.length) return { ...base, ok: null, why: `no control in ${c.sel}` };
      const badEl = ctl.find((e) => (c.op === 'disabled' ? !off(e) : c.op === 'enabled' ? off(e) : !String(e.getAttribute('title') || e.getAttribute('aria-label') || '').toLowerCase().includes(lw)));
      const nm = (e) => (txt(e) || e.getAttribute('title') || e.getAttribute('name') || e.tagName.toLowerCase()).slice(0, 40);
      return { ...base, count: ctl.length, ok: !badEl, why: badEl ? `"${nm(badEl)}" is ${c.op === 'title' ? `titled "${String(badEl.getAttribute('title') || '').slice(0, 60)}"` : (off(badEl) ? 'disabled' : 'enabled')}` : `${ctl.length} control(s), each ${c.op === 'title' ? `titled with "${c.words}"` : c.op}` };
    }
    return { ...base, ok: null, why: `the read has no check "${c.op}"` };
  });
};
// one Done-when page at one width: never throws; read false says why (an unread page is never the release's failure)
export async function readDw(p, d, w, SITE, OUT) {
  await p.setViewportSize({ width: w, height: w > 500 ? 900 : 844 });
  let res; try { res = await p.goto(SITE + d.page, { waitUntil: 'load', timeout: 60000 }); } catch (e) { return { read: false, why: 'not opened: ' + String(e.message || e).slice(0, 160) }; }
  await p.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
  await p.waitForTimeout(800);
  // a section folded shut is still the page's: open every <details> (a drawer such as #3's acknowledged alarm, "Seen by" and its Undo
  // inside it) before reading; nothing is pressed, no request is made (#2067 r2j: verify 3-261217134338 read the board with them shut)
  await p.evaluate(() => document.querySelectorAll('details:not([open])').forEach((d) => { d.open = true; })).catch(() => {});
  await p.waitForTimeout(300);
  let r; try { r = await p.evaluate(look); } catch (e) { return { read: false, why: 'not read: ' + String(e.message || e).slice(0, 160) }; }
  let checks = [];
  if (Array.isArray(d.checks) && d.checks.length) {
    try { checks = await p.evaluate(evalChecks, d.checks); } catch (e) { checks = d.checks.map((c) => ({ key: c.key, ok: null, count: 0, why: 'not evaluated: ' + String(e.message || e).slice(0, 120) })); }
  }
  const status = res ? res.status() : 0;
  const name = fileOf(d.page, w);
  writeFileSync(`${OUT}/${name}.json`, JSON.stringify({ path: d.page, who: d.who, width: w, status, ...r }, null, 1));
  writeFileSync(`${OUT}/${name}.txt`, r.text + '\n\n--- buttons and links by name ---\n' + r.controls.join('\n') + '\n');
  try { await p.screenshot({ path: `${OUT}/${name}.png`, fullPage: true }); } catch {}
  const why = status >= 400 || status === 0 ? `HTTP ${status}` : /\/admin\/login\.php/.test(r.url) ? 'sent to sign in' : r.text.trim().length < 40 ? 'the page showed almost nothing' : '';
  const hay = (r.text + '\n' + r.controls.join('\n')).toLowerCase();
  // #2263 r5f3: layout checks a page can fail (Jason's phone screenshot passed on words alone): no sideways scroll on any page; on the Support
  // ticket page at phone width its main column fills the screen (>=95%), nothing sits beside it, and its number and subject aren't cut
  const lay = [];
  if (!why) {
    lay.push({ words: 'layout: no sideways scroll', found: !!r.wide });
    if (r.layout && r.layout.st && w <= 500) {
      lay.push({ words: 'layout: main column at least 95% of the screen width', found: r.layout.share >= 0.95 });
      lay.push({ words: 'layout: nothing beside the main column', found: (r.layout.beside || []).length === 0 });
      lay.push({ words: 'layout: ticket number and subject not cut', found: (r.layout.numCut || []).length === 0 });
    }
  }
  return { read: !why, why, file: `${name}.txt`, status, landed: r.url, wide: r.wide, scrollW: r.scrollW, viewW: r.viewW, sticksOut: r.sticksOut, fonts: r.fonts, layout: r.layout, checks: why ? checks.map((c) => ({ ...c, ok: null, why: 'the page was not read (' + why + ')' })) : checks, shows: (d.shows || []).map((x) => ({ words: x, found: hay.includes(String(x).toLowerCase()) })).concat(lay) };
}

