// tools/page-audit/live-read-queue.mjs — live-read's `queue` export (the session manager and the CEO, 2026-12-03, #200 r2):
// every open ticket on the Work queue, read the way the queue's own table reads them (#402: /admin/api/config/wq, action list,
// by section, 25 a page from page 0; tv_cb_wq_list), then each ticket's own row from the admin's data API for its fields.
// Read-only: GETs only. readQueue runs inside the signed-in page (Playwright's evaluate), so it uses nothing from this module's
// scope; `get` is given for tests.
export const OPEN_SECTIONS = ['needs', 'active', 'ready', 'backlog'];   // TV_WQ_SECTIONS without 'done' (control-console.php)

export async function readQueue(secs, get) {
  get = get || (async (u) => { try { const r = await fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); return await r.json(); } catch (e) { return { error: String(e) }; } });
  const tickets = []; const seen = new Set(); const errors = [];
  for (const sec of secs) {
    for (let page = 0; page < 80; page++) {
      const j = await get(`/admin/api/config/wq?action=list&per=25&sec=${sec}&page=${page}`);
      if (!j || j.ok === false || !Array.isArray(j.rows)) { errors.push(`${sec} page ${page}: ${(j && j.error && (j.error.message || j.error)) || 'no rows'}`); break; }
      for (const r of j.rows) {
        if (seen.has(r.id)) continue; seen.add(r.id);
        tickets.push({ id: +r.id, section: sec, title: r.title || '', stage: r.stage || '', role: (r.role && r.role.name) || '', area: r.area || '',
          launch: r.launch || '', status: (r.status && r.status.word) || '', sub: r.sub || '', next: (r.next && (r.next.label || r.next.word)) || '' });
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
  }
  return { n: tickets.length, tickets, errors };
}
