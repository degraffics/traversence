// #2536 (release 2b): the lines above the list in Chromium at 1280 and 390, from the pages list_waiting.php wrote. Reads what a person sees;
// no sideways scroll; the turn line folds to its count on a phone and opens on a tap; pictures for the design check.
//   node list_waiting.mjs <out dir of list_waiting.php> <shots dir>
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
import fs from 'node:fs';
const [dir, shots] = process.argv.slice(2); if (!dir || !shots) { console.error('usage: node list_waiting.mjs <pages dir> <shots dir>'); process.exit(2); }
fs.mkdirSync(shots, { recursive: true });
let n = 0, fails = 0; const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : '')); if (!c) fails++; };
const b = await chromium.launch();
for (const w of [1280, 390]) {
  const p = await b.newPage({ viewport: { width: w, height: 900 } });
  for (const f of ['staff', 'jason', 'jason-two', 'pm', 'paused', 'none-open']) {
    await p.goto('file://' + dir + '/' + f + '.html');
    const wide = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    ok(`${f} at ${w}: no sideways scroll`, wide <= 0, wide);
    await p.screenshot({ path: `${shots}/list-${f}-${w}.png`, fullPage: true });
  }
  await p.goto('file://' + dir + '/staff.html');
  const t = p.locator('[data-sq-turn]');
  if (w === 390) {
    ok('390: the turn line is folded to "1 ticket is running, 1 is next"', !(await t.evaluate(d => d.open)) && (await t.locator('summary').innerText()).trim() === '1 ticket is running, 1 is next', await t.innerText());
    await t.locator('summary').click();
    ok('390: a tap opens it: Now and Next', (await t.evaluate(d => d.open)) && /Now: Fix the export button\. Next: Check the integration map by code\./.test(await t.innerText()));
    const box = await t.locator('summary').boundingBox(); ok('390: the turn line is at least 34px tall to tap', box && box.height >= 34, box);
  } else {
    ok('1280: Now and Next show at once, with "One at a time."', /One at a time\.\s*Now: Fix the export button\. Next: Check the integration map by code\./.test(await t.innerText()), await t.innerText());
  }
  await p.goto('file://' + dir + '/jason-two.html');
  ok(`${w}: Jason's ask line reads as a person sees it`, (await p.locator('.sq-ask').innerText()).trim() === '2 tickets wait for your answer: Approve the playbooks draft and Pick one of two names');
  ok(`${w}: each ticket in the ask line is a link to it`, (await p.locator('.sq-ask a').count()) === 2);
  await p.goto('file://' + dir + '/pm.html');
  ok(`${w}: the PM's Escalated heading says "2 to restart"`, /2 to restart/.test(await p.locator('tbody[data-st="Escalated"] .sq-sec').innerText()));
  await p.locator('tbody[data-st="Escalated"] [data-sq-fold]').click().catch(() => {});
  ok(`${w}: still there while Escalated is folded`, await p.locator('tbody[data-st="Escalated"] .sq-rst').isVisible());
  await p.close();
}
await b.close();
console.log(fails ? `${fails} of ${n} FAILED` : `ALL ${n} PASSED`); process.exit(fails ? 1 : 0);
