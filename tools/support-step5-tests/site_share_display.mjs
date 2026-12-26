// #2538 (site share, part 2): the chip on each row, the queue's 24-hour line and the ticket's top-line fact in Chromium at 1280 and 390, from the
// pages site_share_display.php wrote. Reads what a person sees; no sideways scroll; the chip stays one small line; pictures for the design check.
//   node site_share_display.mjs <out dir of site_share_display.php> <shots dir>
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'node:fs';
const [dir, shots] = process.argv.slice(2); if (!dir || !shots) { console.error('usage: node site_share_display.mjs <pages dir> <shots dir>'); process.exit(2); }
fs.mkdirSync(shots, { recursive: true });
let n = 0, fails = 0; const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await b.newPage({ viewport: { width: w, height: 900 } });
  for (const f of ['list', 'list-private', 'ticket']) {
    await p.goto('file://' + dir + '/' + f + '.html');
    const wide = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ok(`${f} at ${w}: no sideways scroll`, wide <= 0, wide);
    await p.screenshot({ path: `${shots}/${f}-${w}.png`, fullPage: true });
  }
  await p.goto('file://' + dir + '/list.html');
  const chips = p.locator('.sq-row .sq-ss');
  ok(`${w}: every row's chip is visible`, (await chips.count()) === 3 && (await chips.evaluateAll(xs => xs.every(x => x.offsetParent !== null))), await chips.count());
  const box = await chips.first().boundingBox();
  ok(`${w}: a chip is one small line (under 24px tall, under 110px wide)`, box && box.height < 24 && box.width < 110, box);
  ok(`${w}: the chip reads "Site N%"`, /^Site \d+%$/.test((await chips.first().innerText()).trim()), await chips.first().innerText());
  const sh = p.locator('.sq-share');
  ok(`${w}: the 24-hour line shows above the table`, await sh.isVisible() && /^Last 24 hours: Site \d+ of \d+ moves/.test((await sh.innerText()).trim()), await sh.innerText());
  await p.goto('file://' + dir + '/list-private.html');
  ok(`${w}: the private row has no chip`, (await p.locator('.sq-row[data-private] .sq-ss').count()) === 0);
  await p.goto('file://' + dir + '/ticket.html');
  const fact = p.locator('.st-one .sq-f .tv-site-share');
  ok(`${w}: the ticket's top line shows "Site N of M moves (P%) · 1 by session"`, await fact.isVisible() && /^Site \d+ of \d+ moves \(\d+%\) · 1 by session$/.test((await fact.innerText()).trim()), await fact.innerText());
  await p.close();
}
await b.close();
console.log(fails ? `${fails} of ${n} FAILED` : `ALL ${n} PASSED`); process.exit(fails ? 1 : 0);
