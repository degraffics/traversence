// #700: the promise check (tools/page-audit/promise-check.mjs; decisions/0181 §2) with fake hooks and a fake opener,
// no network: a good link passes; a 404, a dashboard fallback, a link outside its thing and wrong words are findings;
// no hooks says it waits (never a pass); no staging never runs; the kinds are read from Notify.php's text (and the live
// mirror's, when it's checked out). Run: node tools/path-checker-tests/promise.mjs
import { existsSync, readFileSync } from 'node:fs';
import { promiseCheck, notifyKinds } from '../page-audit/promise-check.mjs';

let bad = 0; const ok = (c, label) => { console.log(c ? 'PASS' : 'FAIL', label); if (!c) bad++; };
const NOTIFY = `<?php final class Notify {
    public const BODIES = [
        'x.body' => ['X.php', 'X', 'pulseBody'],
    ];
    public const KINDS = [
        'biz.order'    => ['A Marketplace order for your business', 'An order was placed.', 'urgent', 'business', 'Your business', true, true, 'system', 'orders'],
        'comment.reply'  => ['A reply to your comment', 'Someone answered a comment you wrote.', 'general', 'member', 'Comments', false, true, 'system', ''],
    ];
}`;
const NOTICES = `<?php final class Notices {
    public const KINDS = [
        'guide_ready'   => ['A guide you asked us to build is ready', 'You tapped Notify me while it was being built.'],
    ];
}`;
const ACC = { members: { member: { email: 'm@x' }, owner: { email: 'o@x' } } };
const STAGING = { site: 'https://staging.example' };
const PAGES = {
  '/orders/7': { status: 200, url: 'https://staging.example/orders/7', text: 'Order 7 Paid by the buyer' },
  '/c/9': { status: 200, url: 'https://staging.example/c/9#r2', text: 'A reply to your comment' },
  '/hub/?town=holbrook': { status: 200, url: 'https://staging.example/hub/?town=holbrook', text: 'Holbrook guide is ready' },
  '/gone': { status: 404, url: 'https://staging.example/gone', text: 'Not found' },
  '/orders/8': { status: 200, url: 'https://staging.example/user/dashboard.php', text: 'Your dashboard' },
  '/orders/9': { status: 200, url: 'https://staging.example/listing/5', text: 'A listing Paid' },
};
const seen = [];
const open = async (link, who) => { seen.push([link, who]); return PAGES[link] || { status: 500, url: link, text: '' }; };
const fire = msgs => ({ fire: async k => msgs[k] || [] });
const good = {
  'biz.order': [{ channel: 'email', link: '/orders/7', words: 'Your order was paid', state: 'Paid', target: '/orders/7' }, { channel: 'push', link: '/orders/7', words: 'Paid', state: 'Paid', target: '/orders/7' }],
  'comment.reply': [{ channel: 'pulse', link: '/c/9', words: 'A reply to your comment', state: 'reply', target: '/c/9' }],
  'notice.guide_ready': [{ channel: 'notice', link: '/hub/?town=holbrook', words: 'Your guide is ready', state: 'ready', target: '/hub/' }],
};

// the kinds, from the text
const kinds = notifyKinds(NOTIFY, NOTICES);
ok(kinds.map(k => k.kind).join(',') === 'biz.order,comment.reply,notice.guide_ready', 'kinds read from KINDS only (not BODIES), notices as notice.<kind>');
ok(kinds[0].for === 'business' && kinds[2].for === 'member', 'who each kind is for');

// a good set: no findings, each opened as its person
let r = await promiseCheck({ ACC, STAGING, hooks: fire(good), open, notifyPhp: NOTIFY, noticesPhp: NOTICES });
ok(r.length === 0 && !r.waits && r.messages === 4, 'good links land on their thing and say their state: no findings');
ok(seen.some(([l, w]) => l === '/orders/7' && w === 'owner') && seen.some(([l, w]) => l === '/c/9' && w === 'member'), 'a business kind opens as the owner, a member kind as the member');

// each failure
const one = async (msg, kind = 'comment.reply') => promiseCheck({ ACC, STAGING, hooks: fire({ ...good, [kind]: [msg] }), open, notifyPhp: NOTIFY, noticesPhp: NOTICES });
r = await one({ channel: 'email', link: '/gone', words: 'x', state: '', target: '/gone' });
ok(r.length === 1 && r[0].rule === 'J01' && /404/.test(r[0].problem) && r[0].kind === 'comment.reply' && r[0].channel === 'email', 'a 404 link is J01');
r = await one({ channel: 'push', link: '/orders/8', words: 'Paid', state: 'Paid', target: '/orders/8' }, 'biz.order');
ok(r.length === 1 && r[0].rule === 'J01' && /dashboard/.test(r[0].problem), 'a dashboard fallback is J01');
r = await one({ channel: 'pulse', link: '/orders/9', words: 'Paid', state: 'Paid', target: '/orders/9' }, 'biz.order');
ok(r.length === 1 && r[0].rule === 'J01' && /not under/.test(r[0].problem), 'a link landing outside its thing is J01');
r = await one({ channel: 'email', link: '/orders/7', words: 'Your order was refunded', state: 'Refunded', target: '/orders/7' }, 'biz.order');
ok(r.length === 1 && r[0].rule === 'J02' && /Refunded/.test(r[0].problem), 'words that don\'t match the page\'s state are J02');
r = await one({ channel: 'notice', words: 'no link', state: '' }, 'notice.guide_ready');
ok(r.length === 1 && /no link/.test(r[0].problem), 'a message with no link is a finding');
r = await promiseCheck({ ACC, STAGING, hooks: fire({ ...good, 'comment.reply': [] }), open, notifyPhp: NOTIFY, noticesPhp: NOTICES });
ok(r.length === 1 && /sent no message/.test(r[0].problem), 'a kind that fires nothing is a finding');

// no hooks: it waits, never a pass; no staging: it never runs (never on live)
r = await promiseCheck({ ACC, STAGING, hooks: null, open, notifyPhp: NOTIFY, noticesPhp: NOTICES });
ok(r.length === 0 && /waits for the staging fire endpoint/.test(r.waits || ''), 'no hooks: waits for the staging fire endpoint, not a pass');
const before = seen.length;
r = await promiseCheck({ ACC, STAGING: null, hooks: fire(good), open, notifyPhp: NOTIFY, noticesPhp: NOTICES });
ok(r.length === 0 && /staging only/.test(r.waits || '') && seen.length === before, 'no staging: nothing is opened (never on live)');

// the live mirror's Notify.php, when it's checked out here
const M = 'traverse-3way-sync/sync-app/lib/';
if (existsSync(M + 'Notify.php')) {
  const live = notifyKinds(readFileSync(M + 'Notify.php', 'utf8'), existsSync(M + 'Notices.php') ? readFileSync(M + 'Notices.php', 'utf8') : '');
  ok(live.length > 10 && live.some(k => k.kind === 'biz.order') && live.some(k => k.kind.startsWith('notice.')), `the live mirror's kinds read (${live.length})`);
}
console.log(bad ? `${bad} failed` : 'all passed'); process.exit(bad ? 1 : 0);
