// The promise check (decisions/0181 §2, "The promise check, part of gate 1"; ticket #700): every kind of outbound
// message (a Notify email, a push, a Pulse row, a notice) is fired on staging, and each link it carries is opened as
// the person it's for. A message fails when its link answers 400 or more, falls back to the dashboard, lands outside the
// thing it names (its target), or opens a page that doesn't say the state its words claim. paths.mjs runs it on
// staging only and blocks the release on any finding; it never runs on live.
//
// The kinds are read from the live code as text (app/lib/Notify.php KINDS; Notices::KINDS join as notice.<kind>, as
// Notify::kinds() does), never a list kept here. Firing a kind is injected (hooks.fire(kind) → [{channel, link, words,
// state, target, who?}]): no staging endpoint fires one yet, so with no hooks the check says it waits for one, never a pass.
import { readFileSync } from 'node:fs';

const block = (src, name) => { const m = src.match(new RegExp(`public const ${name} = \\[([\\s\\S]*?)\\n\\s*\\];`)); return m ? m[1] : ''; };
const keysOf = body => [...body.matchAll(/^\s*'([a-z0-9_.]+)'\s*=>\s*\[([^\n]*)/gm)].map(m => ({ key: m[1], row: m[2] }));

/** Every kind with who it's for: [{kind, for: business|staff|member|any}], from Notify.php and Notices.php as text. */
export function notifyKinds(notifyPhp, noticesPhp = '') {
  const out = [];
  for (const { key, row } of keysOf(block(notifyPhp, 'KINDS'))) {
    const f = [...row.matchAll(/'((?:[^'\\]|\\.)*)'/g)].map(x => x[1]);   // name, what, level, for, group, …
    out.push({ kind: key, for: f[3] || 'any' });
  }
  for (const { key } of keysOf(block(noticesPhp, 'KINDS'))) out.push({ kind: 'notice.' + key, for: 'member' });
  return out;
}

const WHO = { business: 'owner', member: 'member', staff: 'member', any: 'member' };   // staff kinds open as the member test account until a staff opener is passed
const DASH = /^\/(user\/dashboard\.php|dashboard\/?|admin\/?)(\?|#|$)/;
const pathOf = (u, base) => { try { const x = new URL(u, base); return x.pathname + x.search; } catch { return String(u || ''); } };
const words = s => String(s || '').toLowerCase().replace(/[^a-z0-9 ]+/g, ' ').split(/\s+/).filter(w => w.length > 2);

/** Opens a link signed out with fetch (the default opener; paths.mjs passes one that signs in as the account). */
async function fetchOpen(link, _who, base) {
  const r = await fetch(new URL(link, base), { redirect: 'follow' });
  return { status: r.status, url: r.url, text: (await r.text()).replace(/<[^>]+>/g, ' ') };
}

/**
 * promiseCheck({ACC, STAGING, hooks, open, notifyPhp, noticesPhp, budgetMs}) → [{kind, channel, link, problem, rule}]
 * The array carries .kinds (how many were read), .messages (how many links were opened) and .waits (why it didn't run).
 */
export async function promiseCheck({ ACC = null, STAGING = null, hooks = null, open = null, notifyPhp = null, noticesPhp = null, mirror = 'traverse-3way-sync', budgetMs = 300000 } = {}) {
  const T0 = Date.now(); const out = [];
  if (!notifyPhp) { try { notifyPhp = readFileSync(`${mirror}/sync-app/lib/Notify.php`, 'utf8'); } catch { notifyPhp = ''; } }
  if (noticesPhp == null) { try { noticesPhp = readFileSync(`${mirror}/sync-app/lib/Notices.php`, 'utf8'); } catch { noticesPhp = ''; } }
  const kinds = notifyKinds(notifyPhp, noticesPhp); out.kinds = kinds.length; out.messages = 0;
  if (!kinds.length) { out.waits = 'no message kinds read from app/lib/Notify.php'; return out; }
  if (!STAGING) { out.waits = 'staging isn\'t set: the promise check runs on staging only, never on live'; return out; }
  if (!hooks || typeof hooks.fire !== 'function') { out.waits = 'waits for the staging fire endpoint (a staff-only, staging-only endpoint calling Notify::send to a test account)'; return out; }
  const base = STAGING.site || STAGING;
  const opener = open || ((link, who) => fetchOpen(link, who, base));
  for (const k of kinds) {
    if (Date.now() - T0 > budgetMs) { out.push({ kind: k.kind, channel: '', link: '', rule: 'J01', problem: 'the promise check\'s time share ran out before this kind: not checked' }); continue; }
    let msgs;
    try { msgs = await hooks.fire(k.kind); } catch (e) { out.push({ kind: k.kind, channel: '', link: '', rule: 'J01', problem: `firing it failed: ${String(e).slice(0, 120)}` }); continue; }
    if (!Array.isArray(msgs) || !msgs.length) { out.push({ kind: k.kind, channel: '', link: '', rule: 'J01', problem: 'firing it sent no message' }); continue; }
    for (const m of msgs) {
      const bad = (rule, problem) => out.push({ kind: k.kind, channel: m.channel || '', link: m.link || '', rule, problem });
      if (!m.link) { bad('J01', 'the message carries no link'); continue; }
      const who = m.who || WHO[k.for] || 'member';
      if (who !== 'guest' && ACC && !(who === 'owner' ? ACC.members?.owner : ACC.members?.[who])) { bad('J01', `no ${who} test account to open it as`); continue; }
      let r; out.messages++;
      try { r = await opener(m.link, who); } catch (e) { bad('J01', `the link didn't open: ${String(e).slice(0, 100)}`); continue; }
      if (!r || r.status >= 400) { bad('J01', `the link answered ${r ? r.status : 'nothing'}`); continue; }
      const landed = pathOf(r.url || m.link, base); const target = m.target ? pathOf(m.target, base) : '';
      if (DASH.test(landed) && !(target && DASH.test(target))) { bad('J01', `the link fell back to the dashboard (${landed}), not ${target || 'its thing'}`); continue; }
      if (target && !landed.startsWith(target)) { bad('J01', `the link landed on ${landed}, not under ${target}`); continue; }
      const need = words(m.state); const text = String(r.text || '').toLowerCase();
      if (need.length && !need.every(w => text.includes(w))) bad('J02', `the message says "${String(m.words || m.state).slice(0, 60)}"; the page doesn't say "${m.state}"`);
    }
  }
  return out;
}
