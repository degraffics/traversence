// tools/page-audit/live-read-queue.mjs — live-read's `queue` export (the session manager and the CEO, 2026-12-03, #200 r2):
// every open ticket on the Work queue, read the way the queue's own table reads them (#402: /admin/api/config/wq, action list,
// by section, 25 a page from page 0; tv_cb_wq_list), then each ticket's own row from the admin's data API for its fields.
// Read-only: GETs only. readQueue runs inside the signed-in page (Playwright's evaluate), so it uses nothing from this module's
// scope; `get` is given for tests.
// TV_WQ_SECTIONS without 'done' (control-console.php); used only when the table's own counts don't say (#628 G16: #370's release
// #506, live 18:02 UTC 2026-12-10, renamed them by phase, and every verify's read found 0 tickets in the old names)
export const OPEN_SECTIONS = ['needs', 'planning', 'building', 'implementation', 'confirmation', 'stuck'];

export async function readQueue(secs, get, deep) {
  get = get || (async (u) => { try { const r = await fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); return await r.json(); } catch (e) { return { error: String(e) }; } });
  const tickets = []; const seen = new Set(); const errors = [];
  // the sections as the live table has them now: its counts' keys (sec=counts), every one but done; else the names given
  const c = await get('/admin/api/config/wq?action=list&per=25&sec=counts');
  // #186: 'order' (In order) repeats the four stage folds' tickets in the one order; each row's n is its place in it, kept as "order"
  const live = c && c.counts && typeof c.counts === 'object' ? Object.keys(c.counts).filter((k) => !k.startsWith('_') && !k.includes(':') && k !== 'done' && k !== 'order') : [];
  if (live.length) secs = live;
  for (const sec of secs) {
    for (let page = 0; page < 80; page++) {
      const j = await get(`/admin/api/config/wq?action=list&per=25&sec=${sec}&page=${page}`);
      if (!j || j.ok === false || !Array.isArray(j.rows)) { errors.push(`${sec} page ${page}: ${(j && j.error && (j.error.message || j.error)) || 'no rows'}`); break; }
      for (const r of j.rows) {
        if (seen.has(r.id)) continue; seen.add(r.id);
        tickets.push({ id: +r.id, section: sec, title: r.title || '', stage: r.stage || '', role: (r.role && r.role.name) || '', area: r.area || '',
          launch: r.launch || '', status: (r.status && r.status.word) || '', sub: r.sub || '', next: (r.next && (r.next.label || r.next.word)) || '',
          order: r.n ?? null, condition: (r.cond && r.cond.k) || '' });   // #186: its place in the one order (QueueTruth::sortKey), its condition
      }
      if (j.rows.length < 25 || (j.total && tickets.filter((t) => t.section === sec).length >= j.total)) break;
    }
  }
  for (const t of tickets) {   // its own row: stage, lane, due, priority, its Checklist item (goal), what it blocks
    const r = await get(`/admin/api/data.php?action=row&table=control_gauge_tasks&id=${t.id}`);
    const row = (r && (r.row || (r.data && r.data.row))) || {};
    t.ticket = row.ticket || ''; t.stage_key = row.stage || ''; t.lane = row.lane || ''; t.due = row.due_on || ''; t.priority = row.priority ?? null;
    t.checklist = row.goal || ''; t.blocks = row.blocks || row.blocks_ids || ''; t.session = row.session || ''; t.owner = row.owner || ''; t.release = row.rel || '';
    if (!row.id) errors.push(`#${t.id}: its row didn't read`);
    if (deep) {   // #618 (item 10's review): its words, who made it and when, and its History (the logbook's "Task #N …" lines: the newest 15, put oldest first)
      t.what = row.what || ''; t.why = row.why || ''; t.source = row.source || ''; t.goal = row.goal || ''; t.in_scope = row.in_scope || '';
      t.out_scope = row.out_scope || ''; t.done_when = row.done_when || ''; t.created_by = row.who || ''; t.created_at = row.at || '';
      t.hold = row.hold || ''; t.level = row.level || ''; t.asked_by = row.asked_by || ''; t.parent = row.parent_id || ''; t.tier = row.tier ?? null;
      t.history = [];
      // data.php's rows give only each row's _pk, label and time (control_log's label is its tz), so: the newest 15 ids from its
      // first page (newest first), then each line's own row, 15 at once; history_total says how many there are in all
      const h = await get(`/admin/api/data.php?action=rows&table=control_log&q=${encodeURIComponent('Task #' + t.id + ' ')}&sort=id&dir=desc&page=1`);
      const ids = ((h && (h.rows || (h.data && h.data.rows))) || []).map((x) => x._pk ?? x.id).filter((x) => x != null).slice(0, 15);
      t.history_total = (h && (h.total ?? (h.data && h.data.total))) ?? ids.length;
      const got = await Promise.all(ids.map((k) => get(`/admin/api/data.php?action=row&table=control_log&id=${k}`)));
      for (const g of got) { const x = (g && (g.row || (g.data && g.data.row))) || {}; const w = String(x.what || '');
        if (w.startsWith('Task #' + t.id + ' ')) t.history.push([String(x.at || ''), String(x.who || ''), w.slice(0, 400)]); }
      t.history.reverse();
    }
  }
  return { n: tickets.length, tickets, errors };
}
