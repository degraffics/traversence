// tools/page-audit/promise.mjs — the promise check (Launch gate 1, decisions/0181 §1 "The promise check"; ticket #81).
// Every outbound message kind (Notify email, push, Pulse rows, notices) is read from the site's own register
// (/api/message-paths.php: Notify::promiseKinds plus the latest messages' links, Bearer HEALTH_TOKEN), and each link is
// opened as a guest, a member and a business owner (CHECK_ACCOUNTS' members.member and members.owner):
//   - as its audience (a member kind as the member and the owner, a business kind as the owner): the link lands on
//     exactly what it names (no 4xx/5xx, the same path after redirects, not the sign-in page, its #anchor on the page)
//     and the page states a real state (not an error or "not found" page; the kind's own words are there to say);
//   - as anyone else (a guest on a member's link): never a dead end (R26): it reaches the sign-in page or the page
//     itself, never a 404 or a server error.
// A kind whose link the sender gives (link=null, link_source 'caller') is checked through its latest real messages; with
// none yet it is a note, never skipped silently.
//
// Its verdict has the release check's shape (beforeafter.mjs: verdict pass | block | incomplete, blocks [{rule, who, page,
// size, what}]), so a failing message blocks its release like a page drift: `--merge <verdict.json>` adds its blocks to a
// release's before-and-after verdict and turns it to "block". Exit 1 on a block, 2 on incomplete.
//
//   SITE=https://staging… CHECK_ACCOUNTS='{…}' node tools/page-audit/promise.mjs [--out promise.json] [--merge v.json]
//   PROMISE_WHO=guest,member,owner (default all three). Only reads: GET requests and the test accounts' sign-in.
import { readFileSync, writeFileSync } from 'node:fs';
import { SITE as KIT_SITE, ACC, CHECK_TOKEN, memberIn, UA } from './check-kit.mjs';

const SITE = (process.env.SITE || KIT_SITE).replace(/\/$/, '');
const TOKEN = process.env.HEALTH_TOKEN || CHECK_TOKEN;
const WHO = (process.env.PROMISE_WHO || 'guest,member,owner').split(',').map(s => s.trim()).filter(Boolean);
const LIVE_ORIGIN = 'https://traversence.com';   // Notify::SITE: links are made absolute against it, rebased onto SITE here
const arg = (n) => { const i = process.argv.indexOf(n); return i > 0 ? process.argv[i + 1] : ''; };
const SIGNIN = /\/(admin\/login\.php|login\.php|user\/login|sign-?in)/i;
const DEAD = /<title>[^<]*(not found|404|error|went wrong)[^<]*<\/title>|page (was )?not found|no longer (exists|available)|this link (has )?expired/i;

// ---- a tiny cookie-keeping client, shaped like Playwright's ctx.request so check-kit's memberIn signs it in ----------
function client() {
  const jar = new Map();
  const cookie = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
  const keep = (r) => { for (const c of (r.headers.getSetCookie?.() || [])) { const [kv] = c.split(';'); const i = kv.indexOf('='); if (i > 0) jar.set(kv.slice(0, i).trim(), kv.slice(i + 1).trim()); } };
  const wrap = (r, body) => ({ status: () => r.status, ok: () => r.ok, text: async () => body, url: r.url });
  const send = async (url, init = {}) => {
    const r = await fetch(url, { ...init, redirect: 'manual', headers: { 'User-Agent': UA, ...(init.headers || {}), ...(jar.size ? { Cookie: cookie() } : {}) } });
    keep(r); return r;
  };
  return {
    request: {
      get: async (url) => { const r = await send(url); return wrap(r, await r.text()); },
      post: async (url, o = {}) => { const r = await send(url, { method: 'POST', headers: o.headers, body: JSON.stringify(o.data ?? {}) }); return wrap(r, await r.text()); },
    },
    /** Opens a URL following redirects (5 at most): the final status, path, every path passed, and the page. */
    async open(url) {
      const hops = []; let at = url;
      for (let i = 0; i < 6; i++) {
        const r = await send(at); hops.push(new URL(at).pathname);
        const loc = r.headers.get('location');
        if (r.status >= 300 && r.status < 400 && loc) { await r.arrayBuffer().catch(() => {}); at = new URL(loc, at).href; continue; }
        return { status: r.status, path: new URL(at).pathname, hops, html: await r.text() };
      }
      return { status: 0, path: new URL(at).pathname, hops, html: '', error: 'more than 5 redirects' };
    },
  };
}

const rebase = (u) => { if (!u) return ''; if (u.startsWith(LIVE_ORIGIN)) return SITE + u.slice(LIVE_ORIGIN.length); if (u.startsWith('/')) return SITE + u; return u; };
const audienceOk = (aud, who) => aud === 'member' ? who === 'member' || who === 'owner' : aud === 'owner' ? who === 'owner' : false;

/** One link opened by one account: the problems it shows (empty when it keeps its promise). */
export function judge(item, who, got) {
  const p = [];
  const u = new URL(item.url);
  const mine = audienceOk(item.audience, who);
  if (got.error) return [`${got.error}`];
  if (got.status >= 500 || got.status === 0) return [`the link answered ${got.status || 'nothing'}: a dead end`];
  if (got.status === 404 || got.status === 410) return [`the link answered ${got.status}: it doesn't land on what it names`];
  if (DEAD.test(got.html)) p.push('the page it lands on says it is gone or an error: the words don\'t match the real state');
  if (mine) {
    if (SIGNIN.test(got.path) && !SIGNIN.test(u.pathname)) p.push(`signed in as its ${item.audience}, the link still sent ${who} to sign in (${got.path})`);
    else if (got.path !== u.pathname) p.push(`it lands on ${got.path}, not on ${u.pathname} it names`);
    else if (got.status >= 400) p.push(`it answered ${got.status} to its own audience`);
    const anchor = u.hash.slice(1);
    if (anchor && !got.html.includes(anchor)) p.push(`the page has no "#${anchor}" it names`);
    if (item.words && item.words.live === false && !String(item.words.text || '').trim()) p.push('the kind states no words of its own');
  } else if (got.status >= 400 && !SIGNIN.test(got.path)) {
    p.push(`a ${who} opening it gets ${got.status} with no way forward (no sign-in page)`);
  }
  return p;
}

/** The links to check: each kind's own link, and its latest real messages' links (for kinds whose sender gives it). */
export function itemsOf(reg) {
  const byKind = new Map((reg.kinds || []).map(k => [k.kind, k]));
  const items = [], notes = [];
  for (const k of reg.kinds || []) {
    if (k.audience === 'staff') { notes.push(`${k.kind}: staff only, checked by the staff views`); continue; }
    if (k.link) items.push({ kind: k.kind, audience: k.audience, url: rebase(k.link), words: k.words, from: 'register' });
  }
  const seen = new Set();
  for (const m of reg.messages || []) {
    const k = byKind.get(m.kind); if (!k || k.audience === 'staff' || !m.url) continue;
    const url = rebase(m.url); const key = m.kind + ' ' + url; if (seen.has(key)) continue; seen.add(key);
    items.push({ kind: m.kind, audience: k.audience, url, words: k.words, title: m.title, from: 'message' });
  }
  const sent = new Set(items.filter(i => i.from === 'message').map(i => i.kind));
  for (const k of reg.kinds || []) if (!k.link && k.audience !== 'staff' && !sent.has(k.kind)) notes.push(`${k.kind}: its sender gives the link and none was sent yet; checked once one is`);
  return { items, notes };
}

export async function run() {
  const t0 = Date.now();
  const out = { check: 'promise', site: SITE, at: new Date().toISOString(), verdict: 'pass', kinds: 0, checked: 0, blocks: [], notes: [] };
  const finish = () => { out.seconds = Math.round((Date.now() - t0) / 1000); return out; };
  if (!TOKEN) { out.verdict = 'incomplete'; out.notes.push('no HEALTH_TOKEN: the register can\'t be read'); return finish(); }
  let reg;
  try {
    const r = await fetch(SITE + '/api/message-paths.php', { headers: { Authorization: 'Bearer ' + TOKEN, 'User-Agent': UA } });
    reg = await r.json();
    if (!r.ok || !reg.ok) throw new Error(`answered ${r.status} ${JSON.stringify(reg).slice(0, 120)}`);
  } catch (e) { out.verdict = 'incomplete'; out.notes.push('the register /api/message-paths.php: ' + String(e.message || e).slice(0, 200)); return finish(); }
  out.kinds = (reg.kinds || []).length;
  const noLink = (reg.kinds || []).filter(k => !('link' in k));
  for (const k of noLink) out.blocks.push({ rule: 'promise', rule_name: 'Promise check: a message lands on what it names', who: '-', page: '(register)', size: '-', kind: k.kind, what: `${k.kind} is in the register without its link` });
  const { items, notes } = itemsOf(reg); out.notes.push(...notes);
  for (const who of WHO) {
    const c = client();
    if (who !== 'guest') {
      const a = ACC?.members?.[who];
      if (!a) { out.verdict = 'incomplete'; out.notes.push(`no ${who} account in CHECK_ACCOUNTS: its links weren't opened as ${who}`); continue; }
      try { await memberIn(c, a, SITE, TOKEN); } catch (e) { out.verdict = 'incomplete'; out.notes.push(`${who} couldn't sign in: ${String(e.message || e).slice(0, 160)}`); continue; }
    }
    for (const it of items) {
      let got; try { got = await c.open(it.url); } catch (e) { got = { error: 'unreachable: ' + String(e.message || e).slice(0, 120) }; }
      out.checked++;
      for (const what of judge(it, who, got)) out.blocks.push({ rule: 'promise', rule_name: 'Promise check: a message lands on what it names', who, page: new URL(it.url).pathname + new URL(it.url).hash, size: '-', kind: it.kind, what: `${it.kind}${it.title ? ` ("${String(it.title).slice(0, 60)}")` : ''}: ${what}` });
    }
  }
  if (out.blocks.length) out.verdict = 'block';
  return finish();
}

/** Adds the promise check's blocks to a release's before-and-after verdict: any block turns it to "block". */
export function merge(v, p) {
  v.promise = { verdict: p.verdict, kinds: p.kinds, checked: p.checked, blocks: p.blocks.length, notes: p.notes.slice(0, 20) };
  if (p.blocks.length) {
    v.blocks = [...(v.blocks || []), ...p.blocks];
    if (v.verdict !== 'block') v.first = p.blocks[0].what;
    v.verdict = 'block';
  } else if (p.verdict === 'incomplete' && v.verdict === 'pass') v.verdict = 'incomplete';
  return v;
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const r = await run();
  if (arg('--out')) writeFileSync(arg('--out'), JSON.stringify(r, null, 1));
  if (arg('--merge')) { const f = arg('--merge'); writeFileSync(f, JSON.stringify(merge(JSON.parse(readFileSync(f, 'utf8')), r), null, 1)); }
  console.log(`promise check: ${r.verdict} — ${r.kinds} kinds, ${r.checked} links opened, ${r.blocks.length} failing`);
  for (const b of r.blocks.slice(0, 30)) console.log(`  BLOCK ${b.who} ${b.page}: ${b.what}`);
  for (const n of r.notes.slice(0, 10)) console.log(`  note ${n}`);
  process.exit(r.verdict === 'block' ? 1 : r.verdict === 'incomplete' ? 2 : 0);
}
