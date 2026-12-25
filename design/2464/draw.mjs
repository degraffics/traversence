// #2464: draws the code emails (Mailer::sendCode) for the design gate. Nothing is sent: a stand-in Staging.php keeps the HTML.
//   node design/2464/draw.mjs <draft app dir> <live app dir>      (needs php and playwright)
// Writes the PNGs beside this file and prints the measured numbers. Names are invented; the code is a sample.
import { createRequire } from 'module';
import { execFileSync } from 'child_process';
import { copyFileSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'fs';
import { tmpdir } from 'os';
import { dirname, join } from 'path';
import { fileURLToPath } from 'url';
const { chromium } = createRequire(import.meta.url)('playwright');
const [draft, live] = process.argv.slice(2);
if (!draft || !live) { console.error('usage: node draw.mjs <draft app dir> <live app dir>'); process.exit(2); }
const here = dirname(fileURLToPath(import.meta.url));

function emails(app) {
  const dir = mkdtempSync(join(tmpdir(), 'design-2464-'));
  try {
    copyFileSync(join(app, 'lib', 'Mailer.php'), join(dir, 'Mailer.php'));
    writeFileSync(join(dir, 'Staging.php'), `<?php final class Staging { public static array $kept = [];
      public static function holdMail($to, $subject, $text, $html = '', $sender = '', ...$x): bool { self::$kept[] = $html; return true; } }`);
    writeFileSync(join(dir, 'draw.php'), `<?php require __DIR__ . '/Mailer.php';
      // the words StaffLogin and Claims send; the staff number and the names are invented
      $t = "Your code is 297597\\n\\nIt works for 10 minutes. If you didn't just sign in as TV-0000, someone has your password: change it, and tell an owner.\\n\\nTraversence";
      $c = fn ($n) => "Your code to claim $n is: 297597\\n\\nIt expires in 10 minutes. If you didn't ask for this, you can ignore this email.";
      $short = 'Juniper & Clay Pottery'; $long = 'Sagebrushandsandstonetrailoutfittersandcampsupplycompany';
      Mailer::sendCode('a@example.test', '297597', 'staff sign-in code', $t, null, 'https://traversence.com/admin/login.php#code=297597');
      Mailer::sendCode('a@example.test', '297597', 'code to claim ' . $short, $c($short));
      Mailer::sendCode('a@example.test', '297597', 'code to claim ' . $long, $c($long));
      echo json_encode(Staging::$kept);`);
    return JSON.parse(execFileSync('php', [join(dir, 'draw.php')], { encoding: 'utf8' }));
  } finally { rmSync(dir, { recursive: true, force: true }); }
}
const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
const faqFile = readFileSync(join(draft, 'ui/faq/130-privacy-and-your-account/0590-how-is-the-traversence-team-s-access-protected.md'), 'utf8').trim();
const [q, ...a] = faqFile.split('\n');
const NEW = "On a phone at its usual text size, the email fits the screen's width, and you can press anywhere on the button.";
if (!faqFile.includes(NEW)) throw new Error('the FAQ file lacks the new sentence');
const faq = `<body style="margin:0;padding:24px 16px;background:#FFFBF2;color:#3E2B1F;font:16px/1.55 Segoe UI,Roboto,Helvetica,Arial,sans-serif"><div style="max-width:720px;margin:auto">
<p style="font-size:12px;color:#6B5238">Plain render of the FAQ file's text, not the site's FAQ page. The new sentence is marked for reviewers only.</p>
<h3 style="font-size:20px;line-height:1.3">${esc(q.replace(/^### /, ''))}</h3><p>${esc(a.join('\n')).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(NEW, `<mark>${NEW}</mark>`)}</p></div>`;

const d = emails(draft), l = emails(live);
// font sizes only: a fixed line height stays as written
const big = (h) => h.replace(/font-size:(\d+)px/g, (m, v) => `font-size:${v * 2}px`);
const shots = [
  ['signin-draft', d[0], [1280, 390]], ['signin-live', l[0], [1280, 390]],
  ['claim-draft', d[1], [1280, 390]], ['claim-long-name-draft', d[2], [1280, 390]],
  ['signin-draft-large-text', big(d[0]), [390]], ['faq-draft', faq, [1280, 390]],
];
const b = await chromium.launch();
const measure = (p) => p.evaluate(() => {
  const r = (e) => { const x = e.getBoundingClientRect(); return { left: x.left, right: x.right, w: +x.width.toFixed(1), h: +x.height.toFixed(1) }; };
  const head = document.querySelector('td[bgcolor="#3E2B1F"]'), a = document.querySelector('a'), code = document.querySelector('td[style*="user-select"]');
  return { page: document.documentElement.scrollWidth, sideScroll: document.documentElement.scrollWidth - innerWidth,
    card: head && r(head.closest('table')), codeBox: code && r(code), link: a && r(a), button: a && r(a.closest('td')) };
});
for (const [name, html, widths] of shots) for (const w of widths) {
  const p = await b.newPage({ viewport: { width: w, height: 400 }, deviceScaleFactor: 2 });
  await p.setContent(html);
  console.log(`${name}-${w}`, JSON.stringify(await measure(p)));
  // clipped to the screen, as a person first sees it: what runs past the right edge is cut off
  const height = await p.evaluate(() => Math.ceil(document.body.getBoundingClientRect().bottom + 8));
  await p.setViewportSize({ width: w, height });
  await p.screenshot({ path: join(here, `${name}-${w}.png`) });
  await p.close();
}
for (const [name, html] of [['sign-in', d[0]], ['claim', d[1]], ['claim, long name', d[2]]]) {   // numbers only
  const p = await b.newPage({ viewport: { width: 320, height: 800 } }); await p.setContent(html);
  console.log(`320 (no shot) ${name}`, JSON.stringify(await measure(p))); await p.close();
}
for (const [name, html] of [['live, large text', big(l[0])]]) {
  const p = await b.newPage({ viewport: { width: 390, height: 800 } }); await p.setContent(html);
  console.log(`390 (no shot) ${name}`, JSON.stringify(await measure(p))); await p.close();
}
await b.close();
