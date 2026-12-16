// #748 (2026-12-16): "Controls drawn over each other" counts only what's drawn. A closed flyout's items (hidden by an
// ancestor's opacity, a closed <details>, or clipped by its overflow) were counted over the page's controls on every admin
// page (run 49886004450's overlap geometry: the side menu's sections at x 349, width 292). Real overlaps still count,
// including ones an ancestor's overflow doesn't clip: a fixed or absolutely placed control escapes an overflow box that
// isn't its containing block, and the body's overflow is the window's (the CTO's Tier 4 review, 2026-12-16).
//   node tools/piece3-tests/overlap-drawn.test.mjs   (playwright resolvable, as the other piece3 tests)
import { chromium } from 'playwright';
import { extra } from '../page-audit/beforeafter.mjs';
const b = await chromium.launch(); let bad = 0;
const look = async (html, want, what) => {
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } }); await p.setContent(html);
  const o = (await extra(p, 'desktop')).ba.overlap; await p.close();
  const ok = JSON.stringify(o) === JSON.stringify(want); if (!ok) bad++;
  console.log((ok ? 'ok   ' : 'FAIL ') + what + ': ' + JSON.stringify(o));
};
// hidden or clipped: never counted; the one real overlap still is
await look(`<nav><div style="position:absolute;left:300px;top:100px;opacity:0"><a href="/x">Hidden flyout</a></div><div style="position:absolute;left:300px;top:300px;height:0;overflow:hidden"><a href="/y">Clipped flyout</a></div>
<details style="position:absolute;left:300px;top:500px"><summary>Shortcuts</summary><div style="position:absolute;top:100%"><a href="/z">Closed details</a></div></details></nav>
<main><a href="/m" style="position:absolute;left:300px;top:100px">Under the hidden one</a><a href="/c" style="position:absolute;left:300px;top:300px">Under the clipped one</a><a href="/d" style="position:absolute;left:300px;top:522px">Under the closed one</a>
<button style="position:absolute;left:600px;top:100px;width:80px">A</button><button style="position:absolute;left:620px;top:100px;width:80px">B</button></main>`, ['A × B'], 'only the drawn overlap counts');
// real overlaps an overflow box doesn't clip
await look(`<div style="overflow:hidden;height:40px;width:200px"><button style="position:fixed;left:600px;top:100px;width:80px">Fixed pop</button></div>
<button style="position:absolute;left:620px;top:100px;width:80px">Page</button>`, ['Fixed pop × Page'], 'a fixed control escapes its ancestors\' overflow');
await look(`<div style="position:relative"><div style="overflow:hidden;height:10px;width:10px"><button style="position:absolute;left:600px;top:100px;width:80px">Abs pop</button></div></div>
<button style="position:absolute;left:620px;top:108px;width:80px">Page</button>`, ['Abs pop × Page'], 'an absolute control escapes an overflow box that isn\'t its containing block');
await look(`<style>html,body{height:100%;margin:0}body{overflow-x:hidden}</style><div style="height:3000px"></div>
<button style="position:absolute;left:600px;top:2000px;width:80px">Low A</button><button style="position:absolute;left:620px;top:2000px;width:80px">Low B</button>`, ['Low A × Low B'], 'below the fold, with the body\'s overflow (the window\'s) set');
await look(`<div style="position:relative;overflow:hidden;height:10px;width:10px"><button style="position:fixed;left:600px;top:100px;width:80px">Fixed in rel</button></div>
<button style="position:absolute;left:620px;top:100px;width:80px">Page</button>`, ['Fixed in rel × Page'], 'a fixed control escapes a positioned overflow box too');
await look(`<div style="transform:translateX(0);overflow:hidden;height:10px;width:10px"><button style="position:fixed;left:600px;top:100px;width:80px">Fixed in tf</button></div>
<button style="position:absolute;left:620px;top:100px;width:80px">Page</button>`, [], 'a transformed overflow box clips even a fixed control (it holds it)');
await b.close(); process.exit(bad ? 1 : 0);
