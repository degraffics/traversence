// Support queue step 5, r3b: the Related tickets panel in Chromium at 1280 and 390 (related.php writes the HTML).
//   node related.mjs <out dir> [<site root>/website]   (the website dir gives js/tv-time.js; screenshots go to <out dir>/shots when SHOTS=1)
import { createRequire } from 'module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const dir = process.argv[2], site = process.argv[3] || ''; let n = 0, fails = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };
const shots = process.env.SHOTS ? dir + '/shots' : '';
const b = await chromium.launch();
// the page's own fetch is answered here: the session (CSRF) and /api/support.php (it records what was posted)
const stub = `window.__posts=[];window.fetch=function(u,o){var s=String(u);if(s.indexOf('/api/auth/session.php')>-1)return Promise.resolve({json:function(){return Promise.resolve({csrf_token:'t'})}});
 if(s.indexOf('/api/support.php')>-1){var b=JSON.parse(o.body);window.__posts.push(b);var m=b.act==='merge'?'Merged '+b.others.length+' into TRV.':b.act==='unmerge'?'Restored.':b.act==='link'?'Waiting on TRV.':'Task added to '+b.others.length+' tickets.';return Promise.resolve({json:function(){return Promise.resolve({ok:true,data:{message:m}})}});}
 return Promise.reject(new Error('no'));};`;
for (const w of [1280, 390]) {
  const ctx = await b.newContext({ viewport: { width: w, height: 900 }, timezoneId: 'America/Phoenix', locale: 'en-US' }); const p = await ctx.newPage();
  const sw = () => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  await p.addInitScript(stub);
  await p.goto('file://' + dir + '/related.html'); if (site) await p.addScriptTag({ path: site + '/js/tv-time.js' }); await p.waitForTimeout(400);
  const shot = async (name) => { if (shots) { await p.waitForTimeout(400); await p.screenshot({ path: `${shots}/${name}-${w}.png`, fullPage: false }); } };
  ok(`${w}: no sideways scroll in the default state`, await sw(), await p.evaluate(() => document.documentElement.scrollWidth));
  const sumBox = await p.locator('#st-sum').boundingBox(), relBox = await p.locator('#st-rel').boundingBox();
  ok(`${w}: Related tickets is in the left column directly under Details (same left edge, below it)`, relBox.y >= sumBox.y + sumBox.height - 1 && Math.abs(relBox.x - sumBox.x) < 2 && relBox.width === sumBox.width, [sumBox, relBox]);
  const dp = await p.locator('#st-sum > summary .ch svg path').getAttribute('d'), rp = await p.locator('#st-rel > summary .ch svg path').getAttribute('d'), gp = await p.locator('details.grp > summary .ch svg path').first().getAttribute('d');
  ok(`${w}: the Related and group chevrons are the same .ch path as Details'`, dp === rp && rp === gp && dp === 'M6 9l6 6 6-6' && (await p.locator('#st-rel > summary .ch').getAttribute('class')) === 'ch', [dp, rp, gp]);
  if (w === 1280) {
    ok('1280: Details is open on load and Related is open under it', await p.locator('#st-sum[open]').count() === 1 && await p.locator('#st-rel[open]').count() === 1);
  } else {
    ok('390: Details and Related are both folded; the Related bar runs the full width with the count', await p.locator('#st-sum[open]').count() === 0 && (await p.locator('#st-rel').getAttribute('open')) === null && (await p.locator('#st-rel > summary').boundingBox()).width > 380 && /Related tickets\s*\(\d+\)/i.test(await p.locator('#st-rel > summary').innerText()), await p.locator('#st-rel > summary').innerText());
    await shot('related-folded');
    await p.locator('#st-rel > summary').click(); await p.waitForTimeout(100);
  }
  ok(`${w}: Related is open; the Related summary shows its count`, (await p.locator('#st-rel').getAttribute('open')) !== null && /Related tickets\s*\(\d+\)/i.test(await p.locator('#st-rel > summary').innerText()));
  const names = await p.locator('details.grp > summary').evaluateAll((e) => e.map((x) => x.innerText.replace(/\s+/g, ' ').trim().replace(/ \(\d+\)$/, '')));
  ok(`${w}: the groups read Linked, Same Area, Same Category in that order`, JSON.stringify(names) === JSON.stringify(['Linked', 'Same Area', 'Same Category']), names);
  ok(`${w}: Linked is open, Same Area and Same Category are folded`, (await p.locator('details.grp').evaluateAll((e) => e.map((x) => x.open))).join() === 'true,false,false');
  await p.locator('details.grp').nth(1).locator('> summary').click(); await p.locator('details.grp').nth(2).locator('> summary').click(); await p.waitForTimeout(100);
  const rows = p.locator('#st-rel li'); const nr = await rows.count(); let tall = 0, wide = 0;
  for (let i = 0; i < nr; i++) { const li = rows.nth(i); const bb = await li.boundingBox(); const rs = li.locator('.rs'); const top = await li.locator('.rn').boundingBox(); if ((await li.locator('.why').count()) === 0 && bb.height > 56) tall++; if (await rs.evaluate((e) => e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).textOverflow !== 'ellipsis')) wide++; }
  ok(`${w}: every row without a reason line is one line (<= 56px); a long subject is cut with …`, nr >= 6 && tall === 0 && wide === 0, [nr, tall, wide]);
  ok(`${w}: no sideways scroll with Related and its groups open`, await sw());
  await shot('related-open');
  const href = await p.locator('#st-rel a').first().getAttribute('href'); ok(`${w}: a row's ticket # opens /admin/backoffice/support/<id>`, /^\/admin\/backoffice\/support\/\d+$/.test(href), href);
  const mergedLi = p.locator('#st-rel li.merged').first();
  ok(`${w}: the merged row is struck through, its checkbox disabled`, (await mergedLi.locator('input').isDisabled()) && (await mergedLi.locator('.rs').evaluate((e) => getComputedStyle(e).textDecorationLine)) === 'line-through');
  // ticking
  ok(`${w}: no action bar until a row is ticked`, !(await p.locator('#st-rbar').isVisible()));
  const first = p.locator('#st-rel li:not(.merged) input[data-r]'); await first.nth(0).check(); await first.nth(2).check();
  ok(`${w}: ticking two rows shows the action bar with "2 selected"`, await p.locator('#st-rbar').isVisible() && /2 selected/.test(await p.locator('#st-rsel').innerText()));
  if (w === 390) {
    const vis = await p.locator('#st-rbar .st-b:visible').count();
    ok('390: the bar is Merge plus a ⋯ menu (at most two buttons); Link and Add the same task live in the menu', vis === 2 && await p.locator('#st-rbar .more summary').isVisible() && !(await p.locator('#st-rbar .x3').first().isVisible()), vis);
    await p.locator('#st-rbar .more summary').click(); ok('390: the ⋯ menu opens with Link and Add the same task to all, each 44px tall', (await p.locator('#st-rbar .menu button:visible').count()) === 2 && (await p.locator('#st-rbar .menu button').first().boundingBox()).height >= 44);
    await shot('related-ticked-menu'); await p.locator('#st-rbar .menu button[data-ract=task]').click();
  } else {
    ok('1280: the bar shows Merge into this ticket, Link and Add the same task to all; no ⋯', (await p.locator('#st-rbar .st-b:visible').count()) === 3 && !(await p.locator('#st-rbar .more').isVisible()));
    await shot('related-ticked'); await p.locator('#st-rbar [data-ract=task]:visible').click();
  }
  ok(`${w}: Add the same task asks for the task in place (no dialog) and Apply posts task_all for exactly the ticked ids`, await p.locator('#st-rf').isVisible() && await p.locator('#rf-task').isVisible() && !(await p.locator('[data-rneed=link]').isVisible()));
  await p.locator('#rf-task').fill('Check the listing\'s hours'); await p.locator('[data-st=rapply]').click(); await p.waitForTimeout(100);
  const posts = await p.evaluate(() => window.__posts); ok(`${w}: task_all went to /api/support.php with two ids and the task`, posts.length === 1 && posts[0].act === 'task_all' && posts[0].others.length === 2 && posts[0].task === 'Check the listing\'s hours' && posts[0].id > 0, posts);
  // reload for a clean state, then merge and link
  await p.goto('file://' + dir + '/related.html'); if (site) await p.addScriptTag({ path: site + '/js/tv-time.js' });
  await p.locator('#st-rel > summary').evaluate((e) => { e.parentElement.open = true; }); await p.locator('details.grp').nth(1).evaluate((e) => { e.open = true; });
  const t1 = p.locator('#st-rel details.grp').nth(1).locator('input[data-r]').first(); await t1.check();
  if (w === 390) { await p.locator('#st-rbar .more summary').click(); await p.locator('#st-rbar .menu button[data-ract=link]').click(); } else await p.locator('#st-rbar [data-ract=link]:visible').click();
  ok(`${w}: Link asks "How": this ticket waits on it, or a group`, await p.locator('#rf-how').isVisible() && (await p.locator('#rf-how option').allTextContents()).length === 2 && !(await p.locator('#rf-task').isVisible()));
  ok(`${w}: Link also asks "Why" in place (kept on both tickets)`, await p.locator('#rf-reason').isVisible());
  await p.locator('[data-st=rapply]').click(); await p.waitForTimeout(100);
  await p.locator('#rf-reason').fill('its fix comes first'); await p.locator('[data-st=rapply]').click(); await p.waitForTimeout(100);
  ok(`${w}: Apply posts link with how=wait, the ticked id and the reason`, await p.evaluate(() => window.__posts.length === 1 && window.__posts[0].act === 'link' && window.__posts[0].how === 'wait' && window.__posts[0].others.length === 1 && window.__posts[0].reason === 'its fix comes first'));
  await p.goto('file://' + dir + '/related.html'); if (site) await p.addScriptTag({ path: site + '/js/tv-time.js' });
  await p.locator('#st-rel').evaluate((e) => { e.open = true; }); await p.locator('details.grp').nth(1).evaluate((e) => { e.open = true; });
  const t2 = p.locator('#st-rel details.grp').nth(1).locator('input[data-r]'); await t2.nth(0).check(); const id0 = await t2.nth(0).inputValue();
  await p.locator('#st-rbar [data-ract=merge]:visible').click(); await p.waitForTimeout(150);
  ok(`${w}: Merge posts at once and the row becomes a merged row (struck, disabled, "Merged") with the Undo line below`, await p.evaluate(() => window.__posts[0].act === 'merge') && await p.locator(`#st-rel li[data-rid="${id0}"].merged`).count() >= 1 && await p.locator('#st-rundo').isVisible() && /Merged 1/.test(await p.locator('#st-rmsg').innerText()) && !(await p.locator('#st-rbar').isVisible()));
  await shot('related-merged');
  await p.addScriptTag({ path: site + '/js/tv-ask.js' });
  await p.locator('#st-rundob').click(); await p.waitForTimeout(200);
  ok(`${w}: Undo asks for the reason in a TvAsk panel (no browser dialog); nothing is posted yet`, await p.locator('.tv-ask').isVisible() && !(await p.evaluate(() => window.__posts.some((x) => x.act === 'unmerge'))));
  await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(100);
  ok(`${w}: an empty reason keeps the panel open with the notice, and posts nothing`, await p.locator('.tv-ask').isVisible() && !(await p.evaluate(() => window.__posts.some((x) => x.act === 'unmerge'))));
  await p.keyboard.press('Escape'); await p.waitForTimeout(100);
  ok(`${w}: Esc closes the panel, nothing is posted`, (await p.locator('.tv-ask').count()) === 0 && !(await p.evaluate(() => window.__posts.some((x) => x.act === 'unmerge'))));
  await p.locator('#st-rundob').click(); await p.waitForTimeout(200); await p.locator('.tv-ask-in').fill('merged by mistake'); await p.locator('.tv-ask button[type=submit]').click(); await p.waitForTimeout(200);
  ok(`${w}: Undo posts unmerge for the merged id with the reason`, await p.evaluate((i) => window.__posts.some((x) => x.act === 'unmerge' && x.others.includes(i) && x.reason === 'merged by mistake'), id0));
  ok(`${w}: no sideways scroll after all of it`, await sw());
  await ctx.close();
}
await b.close(); console.log(`\n${n} checks, ${fails} failed`); process.exit(fails ? 1 : 0);
