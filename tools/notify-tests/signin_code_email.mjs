// #2464: the code email (Mailer::sendCode) fits a phone, its whole button can be pressed, and at 1280 it looks as it did but for the button's line height.
//   node tools/notify-tests/signin_code_email.mjs <app dir>
// Draws the real sendCode's HTML (Mailer.php beside a stand-in Staging.php that keeps the message: nothing is sent) in Chromium.
// signin_code_email-before.html is the sign-in email as live's Mailer drew it on 2026-12-25 (sample code), the "as it was" side.
// Not a mail program: Outlook for Windows is checked only by reading the markup it needs.
import { createRequire } from 'module';
import { execFileSync } from 'child_process';
import { copyFileSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'fs';
import { tmpdir } from 'os';
import { dirname, join } from 'path';
import { fileURLToPath } from 'url';
const { chromium } = createRequire(import.meta.url)('playwright');
const app = process.argv[2];
if (!app) { console.error('usage: node signin_code_email.mjs <app dir>'); process.exit(2); }
let fails = 0, n = 0;
const ok = (name, c, got) => { n++; console.log((c ? 'PASS ' : 'FAIL ') + name + (!c && got !== undefined ? ' — ' + JSON.stringify(got) : '')); if (!c) fails++; };

const dir = mkdtempSync(join(tmpdir(), 'code-email-'));
let mails;
try {
  copyFileSync(join(app, 'lib', 'Mailer.php'), join(dir, 'Mailer.php'));
  writeFileSync(join(dir, 'Staging.php'), `<?php final class Staging { public static array $kept = [];
    public static function holdMail($to, $subject, $text, $html = '', $sender = '', ...$x): bool { self::$kept[] = compact('subject', 'text', 'html'); return true; } }`);
  writeFileSync(join(dir, 'draw.php'), `<?php require __DIR__ . '/Mailer.php';
    $t = "Your code is 297597\\n\\nIt works for 10 minutes. If you didn't try to sign in, tell an owner.\\n\\nTraversence";
    Mailer::sendCode('a@example.test', '297597', 'staff sign-in code', $t, null, 'https://traversence.com/admin/login.php#code=297597');
    Mailer::sendCode('a@example.test', '297597', 'code to claim Llanfairpwllgwyngyllgogerychwyrndrobwllllantysiliogogogoch <Trading> Company', $t);
    echo json_encode(Staging::$kept);`);
  mails = JSON.parse(execFileSync('php', [join(dir, 'draw.php')], { encoding: 'utf8' }));
} finally { rmSync(dir, { recursive: true, force: true }); }
const [signin, claim] = mails.map((m) => m.html);
const before = readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'signin_code_email-before.html'), 'utf8');

const b = await chromium.launch();
const open = async (html, w) => { const p = await b.newPage({ viewport: { width: w, height: 900 } }); await p.setContent(html); return p; };
const wide = (p) => p.evaluate(() => document.documentElement.scrollWidth);
const seen = (p) => p.evaluate(() => {   // what a person sees: each line of text and each coloured or bordered box, where it is
  const at = (r) => [r.x, r.y, r.width, r.height].map((v) => Math.round(v * 10) / 10); const out = [];
  document.querySelectorAll('[bgcolor], td[style*="border"]').forEach((e) => out.push(['box', ...at(e.getBoundingClientRect())]));
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  for (let t; (t = w.nextNode());) { const r = document.createRange(); r.selectNodeContents(t); for (const q of r.getClientRects()) out.push([t.data.trim().slice(0, 20), ...at(q)]); }
  return out;
});

for (const w of [390, 320]) {
  for (const [name, html] of [['sign-in', signin], ['claim, a very long name', claim]]) {
    const p = await open(html, w); const got = await wide(p);
    ok(`${w}: ${name}: the email is ${w} wide, no sideways scroll`, got === w, got); await p.close();
  }
}
for (const w of [390, 1280]) {
  const p = await open(signin, w);
  const a = await p.evaluate(() => { const l = document.querySelector('a'), r = l.getBoundingClientRect(), c = l.closest('td').getBoundingClientRect();
    const at = (x, y) => { const e = document.elementFromPoint(x, y); return !!e && !!e.closest('a'); };
    return { h: r.height, w: r.width, cell: [c.width, c.height], corners: [at(c.left + 3, c.top + 3), at(c.right - 3, c.top + 3), at(c.left + 3, c.bottom - 3), at(c.right - 3, c.bottom - 3)] }; });
  ok(`${w}: the button's link is at least 44 px high`, a.h >= 44, a);
  ok(`${w}: the whole button can be pressed, to its corners`, a.corners.every(Boolean) && Math.abs(a.w - a.cell[0]) < 1 && Math.abs(a.h - a.cell[1]) < 1, a);
  await p.close();
}
{   // a phone set to large text: the button's words may take two lines, never on top of each other (the simulation, move 22093)
  const p = await open(signin.replace(/font-size:(\d+)px/g, (m, v) => `font-size:${v * 2}px`), 390);
  const got = await p.evaluate(() => { return [...document.querySelectorAll('a, p')].map((e) => getComputedStyle(e)).filter((c) => c.lineHeight !== 'normal').map((c) => ({ line: parseFloat(c.lineHeight), font: parseFloat(c.fontSize) })); });
  ok('390, text twice as large: the button\'s and the paragraph\'s lines are clear of each other', got.length >= 2 && got.every((x) => x.line >= x.font * 1.2), got); await p.close();
}
{   // the one difference at 1280: the old button's height followed the computer's font (42 to 45 px); it is 44 now. So the old email is
    // compared with that alone put in, and the difference itself is held to 3 px (release-send's machine, move 22130: 42 there, 44 here)
  const was = 'display:inline-block;font-family'; const link = before.indexOf('<a href'); const at = before.indexOf(was, link);
  const o = await open(at > 0 ? before.slice(0, at) + 'line-height:1.25;' + before.slice(at) : '', 1280), p = await open(signin, 1280), w = await open(before, 1280);
  const [x, y] = [await seen(o), await seen(p)];
  ok('1280: but for the button\'s line height, every box and every line of text is where it was', x.length > 8 && JSON.stringify(x) === JSON.stringify(y), { before: x, after: y });
  ok('1280: but for the button\'s line height, it looks the same, pixel for pixel', (await o.screenshot({ fullPage: true })).equals(await p.screenshot({ fullPage: true })));
  const tall = (q) => q.evaluate(() => document.querySelector('a').closest('td').getBoundingClientRect().height); const [h0, h1] = [await tall(w), await tall(p)];
  ok('1280: the button is 44 px high, within 3 px of what it was', h1 === 44 && Math.abs(h1 - h0) <= 3, [h0, h1]); await w.close();
  const card = await p.evaluate(() => document.querySelector('table table').getBoundingClientRect().width);
  ok('1280: the card is 480 wide', card === 480, card);
  await o.close(); await p.close();
}
{
  const p = await open(before, 390); const got = await wide(p);
  ok('the check itself sees the fault: the email as it was is wider than 390', got > 390, got); await p.close();
}
// as Outlook for Windows reads it: its own parts switched on, max-width gone (the CTO, move 22090)
const outlook = (html) => html.replace(/<!--\[if mso\]>(.*?)<!\[endif\]-->/g, '$1').replace(/max-width:[^;"]*;?/g, '');
for (const [name, html] of [['sign-in', signin], ['claim, a very long name', claim]]) {
  const p = await open(outlook(html), 1280);
  const got = await p.evaluate(() => ({ card: document.querySelector('td[bgcolor="#3E2B1F"]').closest('table').getBoundingClientRect().width, back: document.querySelector('table').getBoundingClientRect().width, window: document.body.clientWidth }));
  ok(`Outlook's parts on, no max-width, 1280: ${name}: the card is 480 wide and the background fills the window`, got.card === 480 && got.back === got.window - 16, got);
  await p.close();
}
await b.close();

// Outlook for Windows ignores max-width and a link's padding: its own 480 frame, whole and closed, and the button cell's padding
for (const [name, html] of [['sign-in', signin], ['claim', claim]]) {
  const mso = [...html.matchAll(/<!--\[if mso\]>(.*?)<!\[endif\]-->/g)].map((m) => m[1]);
  ok(`${name}: Outlook gets a 480 frame, opened and closed`, mso.length === 2 && /^<table [^>]*width="480"[^>]*><tr><td>$/.test(mso[0]) && mso[1] === '</td></tr></table>', mso);
}
ok('Outlook: the button cell has its own padding', /<td bgcolor="#92400E" style="[^"]*mso-padding-alt:12px 28px/.test(signin));
ok('the name is escaped', claim.includes('&lt;Trading&gt;') && !claim.includes('<Trading>'));
ok('the button opens the sign-in page with the code filled in', signin.includes('<a href="https://traversence.com/admin/login.php#code=297597"') && (signin.match(/<a /g) || []).length === 1);
ok('no button without a link', !claim.includes('<a '));
ok('the subject still opens with the code', mails[0].subject === '297597 is your Traversence staff sign-in code', mails[0].subject);
console.log(`${n - fails}/${n} passed`);
process.exit(fails ? 1 : 0);
