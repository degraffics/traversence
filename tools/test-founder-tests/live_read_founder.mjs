// #2263 move 20671: the live read signs in as the test Founder for the Founder-only pages (READ=founder, or AS=founder; a Done-when
// page whose who is 'founder' in its own window), with the read-only fence, and says so when CHECK_ACCOUNTS has no staff.founder yet.
// No network: the runs below stop before the browser, and the rest reads the script. Run: node tools/test-founder-tests/live_read_founder.mjs
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
const HERE = dirname(fileURLToPath(import.meta.url)); const LR = join(HERE, '..', 'page-audit', 'live-read.mjs');
let pass = 0, fail = 0; const t = (n, ok, got) => { if (ok) { pass++; console.log(`PASS  ${n}`); } else { fail++; console.log(`FAIL  ${n}${got !== undefined ? ' — ' + JSON.stringify(got).slice(0, 300) : ''}`); } };
const run = (env) => spawnSync(process.execPath, [LR], { env: { ...process.env, CHECK_ACCOUNTS: "", AS: "", ...env }, encoding: 'utf8', timeout: 60000 });
const noFounder = JSON.stringify({ staff: { executive: { staff_id: 'TRV-0002', password: 'x', totp: 'ABCDEFGHIJKLMNOP' } } });
let r = run({ READ: 'founder', CHECK_ACCOUNTS: noFounder, OUT: '/tmp/lr-founder-test' });
t('READ=founder with no staff.founder in CHECK_ACCOUNTS stops, naming what is missing and where it is made', r.status === 1 && /no staff\.founder login yet \(System Configuration → Test accounts/.test(r.stdout), r.stdout + r.stderr);
r = run({ READ: 'board', AS: 'founder', CHECK_ACCOUNTS: noFounder, OUT: '/tmp/lr-founder-test' });
t('AS=founder on any read does the same', r.status === 1 && /no staff\.founder login yet/.test(r.stdout), r.stdout + r.stderr);
const src = readFileSync(LR, 'utf8');
t('READ=founder reads Direct upload (with the ticket from the order/run field)', /founder: \(\) => \[`\/admin\/config\/directupload\$\{/.test(src));
t('the login read as is the test Founder when asked, else the test Executive', src.includes("const exec = ACC?.staff?.[AS];") && src.includes("? 'founder' : 'executive'"));
t('a Done-when page read as the Founder signs the test Founder in, in its own window', src.includes("const a = ACC?.staff?.[who]") && src.includes("who === AS ? p :"));
t('that window has the same fence: nothing but GET and HEAD after the sign-in', (src.match(/\['GET', 'HEAD'\]\.includes\(r\.request\(\)\.method\(\)\)/g) || []).length >= 3);
t('with no staff.founder, its pages are recorded not read, with why (never a pass)', src.includes("read: false, why }") && src.includes('NO_FOUNDER'));
const wf = readFileSync(join(HERE, '..', '..', '.github', 'workflows', 'live-read.yml'), 'utf8');
t('live-read.yml offers read=founder and the "as" input', /options: \[[^\]]*\bfounder\b/.test(wf) && /\n      as:\n/.test(wf) && /AS: \$\{\{ inputs\.as \}\}/.test(wf));
console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
