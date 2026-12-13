PLAN:
Assumes: ticket row `at` is the task's created UTC datetime (control_gauge_tasks.at, used in tv_cb_wq_trow as `$t['at']`). The ticket's own `at` never changes, so it is the entered time; `age`/`at` stay activity.
Assumes: TvTime.fmt(iso) exists (already used by wqAge) and TvAsk.say takes (msg,{anchor}).
- control-console.php::tv_cb_wq_trow: add `entered` (gmdate c of created ts), `sort['entered']`, and a `New` chip (k 'new', w 'New', t 'Entered <time>') on open tickets entered under 24 h ago. No per-user read state, nothing new stored. The status word is untouched.
- tv_cb_wq_list: add 'entered' to the allowed sort keys; bad keys are still ignored; default section order unchanged.
- CSS: .wq-chip.new, brand colour, with a word plus a leading ✦ mark (never colour alone); the entered line wraps at 390.
- admin-control.js: wqtRow shows "Entered <time>" under the title (data-tv-time); WQ_COLS gets Entered, so the header sort and the phone card Sort select offer it. Because the second-click toggle gives asc then desc, the entered column first sorts newest first (desc). Notice: wqtRefresh compares ids seen before and says "N new since you opened this" via TvAsk.say. The existing 30 s redraw picks up new tickets.
- tools.php config/wq: add ['entered','Entered','text'] to columns.
- Tests and faq.md are written by the apply session.

FILES:
app/admin/control-console.php @ b96488b79256e119
website/js/admin-control.js @ fb703302527ff1b8
app/admin/tools.php @ 2365aa74237d1c5c

CHANGES:
=== app/admin/control-console.php ===
<<<<<<< OLD
    if (!$closed) {
        if ($lvW !== '') $chips[] = ['k' => (string) $t['level'], 'w' => $lvW, 't' => QueueTruth::LEVELS[(string) $t['level']][2] ?? ''];
=======
    $entTs = $ts($t['at']);
    if (!$closed) {
        if ($entTs && $now - $entTs < 86400) $chips[] = ['k' => 'new', 'w' => '✦ New', 't' => 'Entered ' . gmdate('M j, H:i', $entTs) . ' UTC'];
        if ($lvW !== '') $chips[] = ['k' => (string) $t['level'], 'w' => $lvW, 't' => QueueTruth::LEVELS[(string) $t['level']][2] ?? ''];
>>>>>>> NEW
<<<<<<< OLD
        'at' => gmdate('c', $at), 'age' => tv_cb_wq_ago($now - $at), 'last' => $last ? gmdate('c', $last) : '',
=======
        'at' => gmdate('c', $at), 'age' => tv_cb_wq_ago($now - $at), 'last' => $last ? gmdate('c', $last) : '',
        'entered' => $entTs ? gmdate('c', $entTs) : '',
>>>>>>> NEW
<<<<<<< OLD
'age' => $at, 'due' => $due !== '' ? (int) strtotime($due . ' UTC') : PHP_INT_MAX],
=======
'age' => $at, 'entered' => $entTs, 'due' => $due !== '' ? (int) strtotime($due . ' UTC') : PHP_INT_MAX],
>>>>>>> NEW
<<<<<<< OLD
    if (!in_array($sortKey, ['id', 'title', 'stage', 'role', 'area', 'age', 'due'], true)) $sortKey = '';
=======
    if (!in_array($sortKey, ['id', 'title', 'stage', 'role', 'area', 'age', 'entered', 'due'], true)) $sortKey = '';
>>>>>>> NEW
<<<<<<< OLD
#cb .wq-chip.due{background:#F6F1E4;color:#5A4632}
=======
#cb .wq-chip.due{background:#F6F1E4;color:#5A4632}#cb .wq-chip.new{background:var(--tv-btn,#92400E);border-color:var(--tv-btn,#92400E);color:var(--tv-btn-text,#F6F1E4)}#cb .wq-ent{display:block;color:var(--tv-meta,#6B5B45);font-size:.74rem;white-space:normal;overflow-wrap:anywhere}
>>>>>>> NEW

=== website/js/admin-control.js ===
<<<<<<< OLD
  var WQ_COLS = [['Status', ''], ['ID', 'id'], ['Title', 'title'], ['Stage', 'stage'], ['Assigned role', 'role'], ['Area', 'area'], ['Age', 'age'], ['Next action', '']];
=======
  var WQ_COLS = [['Status', ''], ['ID', 'id'], ['Title', 'title'], ['Stage', 'stage'], ['Assigned role', 'role'], ['Area', 'area'], ['Age', 'age'], ['Next action', ''], ['Entered', 'entered']];
>>>>>>> NEW
<<<<<<< OLD
      + (r.sub ? '<span class="wq-sub"
=======
      + (r.entered ? '<span class="wq-ent">Entered <time datetime="' + E(r.entered) + '" data-tv-time>' + E(wqAge(r.entered)) + '</time></span>' : '')
      + (r.sub ? '<span class="wq-sub"
>>>>>>> NEW
<<<<<<< OLD
      var th = WQ_COLS.map(function (c, i) {
        var label = i === 6 ? ageL : c[0],
=======
      var th = WQ_COLS.filter(function (c) { return c[1] !== 'entered'; }).map(function (c, i) {
        var label = i === 6 ? ageL : c[0],
>>>>>>> NEW
<<<<<<< OLD
      var c = j.counts || {}; sec._wqt.counts = c;
=======
      var c = j.counts || {}; sec._wqt.counts = c;
      var ids = {}; Object.keys(sec._wqt.sec).forEach(function (k) { (sec._wqt.sec[k].rows || []).forEach(function (r) { ids[r.id] = 1; }); });
      if (sec._wqt.seen) { var nn = 0; Object.keys(sec._wqt.sec).forEach(function (k) { (sec._wqt.sec[k].rows || []).forEach(function (r) { if (!sec._wqt.seen[r.id] && (r.chips || []).some(function (x) { return x.k === 'new'; })) nn++; }); });
        if (nn && window.TvAsk) TvAsk.say(nn + ' new since you opened this', { anchor: sec.querySelector('[data-wq-ta]') }); }
      sec._wqt.seen = ids;
>>>>>>> NEW

=== app/admin/tools.php ===
<<<<<<< OLD
['age', 'Age', 'text'], ['next', 'Next action', 'action']],
=======
['age', 'Age', 'text'], ['entered', 'Entered', 'text'], ['next', 'Next action', 'action']],
>>>>>>> NEW

QUESTIONS:
- None.
