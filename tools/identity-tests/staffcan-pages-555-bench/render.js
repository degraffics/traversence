// #555's renders: each changed page on the build's bench, as the test Executive (and two refusal/greyed views), at 1280 and 390.
//   node render.js <out dir>
const { chromium } = require('playwright');
const out = process.argv[2];
const shots = [
  ['exec', '/admin/landmarks.php', 'exec-landmarks'], ['exec', '/admin/journeys.php', 'exec-journeys'],
  ['exec', '/admin/nations.php?id=1', 'exec-nation-save'], ['exec', '/admin/suggestion.php?id=7', 'exec-suggestion'],
  ['staffcon', '/admin/journeys.php', 'staffcontent-journeys-greyed'], ['staffcon', '/admin/nations.php?id=1', 'staffcontent-nation-save-greyed'],
  ['sales', '/admin/landmarks.php', 'sales-landmarks-refused'],
];
(async () => {
  const b = await chromium.launch();
  for (const [who, path, name] of shots) for (const w of [1280, 390]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w > 500 ? 900 : 844 } });
    await ctx.addCookies([{ name: 'traversence_session', value: 'bench' + who, domain: '127.0.0.1', path: '/' }]);
    const p = await ctx.newPage();
    const r = await p.goto('http://127.0.0.1:8555' + path, { waitUntil: 'load' });
    const [sw, vw] = await p.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    await p.screenshot({ path: `${out}/${name}-${w}.png`, fullPage: true });
    console.log(`${name} ${w}: HTTP ${r.status()}, ${sw} wide in ${vw}${sw > vw ? ' SIDEWAYS SCROLL' : ''}`);
    await ctx.close();
  }
  await b.close();
})();
