// #748 (2026-12-16): "Controls drawn over each other" counts only what's drawn. A closed flyout's items (hidden by an
// ancestor's opacity, or clipped by its overflow) were counted over the page's controls on every admin page (run
// 49886004450's overlap geometry: the side menu's sections at x 349, width 292). Real overlaps still count.
//   node tools/piece3-tests/overlap-drawn.test.mjs   (playwright resolvable, as the other piece3 tests)
import { chromium } from 'playwright';
import { extra } from '../page-audit/beforeafter.mjs';
const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
await p.setContent(`<nav><div style="position:absolute;left:300px;top:100px;opacity:0"><a href="/x">Hidden flyout</a></div><div style="position:absolute;left:300px;top:300px;height:0;overflow:hidden"><a href="/y">Clipped flyout</a></div></nav>
<main><a href="/m" style="position:absolute;left:300px;top:100px">Under the hidden one</a><a href="/c" style="position:absolute;left:300px;top:300px">Under the clipped one</a>
<button style="position:absolute;left:600px;top:100px;width:80px">A</button><button style="position:absolute;left:620px;top:100px;width:80px">B</button></main>`);
const o = (await extra(p, 'desktop')).ba.overlap; await b.close();
const ok = JSON.stringify(o) === JSON.stringify(['A × B']);
console.log((ok ? 'ok   ' : 'FAIL ') + 'only the drawn overlap counts: ' + JSON.stringify(o)); process.exit(ok ? 0 : 1);
