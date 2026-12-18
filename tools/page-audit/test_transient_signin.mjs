// #2079: staging's 'Database connection failed' is transient (#284); a real wrong-password answer is not.
import { transient } from './check-kit.mjs';
const cases = [
  ['member sign-in a@b: 500 {"error":"Database connection failed"}', true],
  ['Database connection failed', true],
  ['unreachable: member sign-in x couldn\'t reach the site', true],
  ['member sign-in a@b: 401 {"error":"Incorrect email or password"}', false],
  ['member sign-in a@b: 403 {"error":"Wrong password"}', false],
];
let ok = 0;
for (const [m, want] of cases) { const got = transient(new Error(m)); if (got === want) ok++; else console.log('FAIL', m, got); }
console.log(`${ok} of ${cases.length}`);
process.exit(ok === cases.length ? 0 : 1);
