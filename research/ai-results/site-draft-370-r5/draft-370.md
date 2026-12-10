PLAN:
Replace TV_WQ_SECTIONS in place with seven groups (needs, planning, building, implementation, confirmation, stuck, done). trow assigns each ticket's group, adds raw sort values, and tv_cb_wq_sections orders each group. list applies a whitelisted sort and dir by stable usort before paging, and counts every group. tables shows each fold's count in its summary. admin-control.js sends sort/dir, turns header cells into aria-sort buttons that reload that group, adds a sort select for phone cards, and fills the new keys and counts.

Assumes: GaugeTasks::STAGES['work'] keys (planning, building, implementation, confirmation) give the work-group index. The audit and resolution stage keys map by position (audit found/diagnosing/confirmed to planning/building/implementation; resolution brief/waiting/decided to planning/building/implementation). A Tier 5 waiting ticket stays in needs, which the existing $tier5 test already identifies.
Assumes: TV_WQ_SECTIONS is referenced only inside tv_cb_wq_tables, tv_cb_wq_sections and the wq code, so replacing it in place is safe.
Assumes: the existing 'sec' query param may now be any of the seven keys or "counts"; the default 'backlog' in tv_cb_wq_list no longer exists, so the default becomes 'planning'.
Assumes: GaugeTasks::HOLD is 'hold' (confirmed in the ticket); a parked ticket has $sg === HOLD and goes to stuck, as does a stale one.
Assumes: Needs Founder's one-at-a-time slicing and the Filters' 'merged' option (which lives in done) stay unchanged. A `data-wqt-sort` attribute on the card sort select is assumed to be styled by existing select CSS.
Not changed: the style block in tv_cb_workqueue. Header buttons and the sort select take the existing .wq-t th and form-control look and are checked at 1280 and 390 by the apply session.
Test the apply session adds: tools/queue-table-tests/groups.php.

FILES:
app/admin/control-console.php @ 21d20668e4ebb0f6
website/js/admin-control.js @ 0809086039153f2b

CHANGES:
=== app/admin/control-console.php ===
<<<<<<< OLD
    'needs' => ['Needs Founder', 'Tier 5: rulings only you can make', true, 'Waiting for'],
    'active' => ['Active now', 'a session is working on it', true, 'Working for'],
    'ready' => ['Ready to run', 'Building and held by a role; Request session asks the session manager to start one', false, 'Ready for'],
    'backlog' => ['Backlog and stale', 'Planning with no session. Stale: no activity for 7+ days and past due, or a duplicate', false, 'Quiet for'],
    'done' => ['Done and withdrawn this week', 'closed in the last 7 days, by its own check or withdrawn with a reason', false, 'Closed'],
];
=======
    'needs' => ['Needs Founder', 'Tier 5: rulings only you can make', true, 'Waiting for'],
    'planning' => ['Planning', 'scope, decision and an owner are being set', true, 'In stage for'],
    'building' => ['Building', 'a release is being made', true, 'In stage for'],
    'implementation' => ['Implementation', 'its release is going live', true, 'In stage for'],
    'confirmation' => ['Confirmation', 'every step is being confirmed', true, 'In stage for'],
    'stuck' => ['Stuck', 'on hold, or stale: no activity for 7+ days and past due, or a duplicate', false, 'Quiet for'],
    'done' => ['Done', 'completed or withdrawn: out of the working list', false, 'Closed'],
];
>>>>>>> NEW
<<<<<<< OLD
    $sec = $closed ? 'done' : ($tier5 ? 'needs' : ($parked ? 'backlog' : ($st === 'working' || $st === 'fixing' ? 'active' : ($ready ? 'ready' : 'backlog'))));
=======
    $stKeys = array_keys(GaugeTasks::STAGES['work']);   // planning, building, implementation, confirmation
    $sIdx = array_search($sg, array_keys(GaugeTasks::STAGES[$tk] ?? GaugeTasks::STAGES['work']), true);
    $grp = $stKeys[min(count($stKeys) - 1, $sIdx === false ? 0 : (int) $sIdx)];   // work/audit/resolution map by index
    $staleEarly = !$closed && ((int) ($t['_dup'] ?? 0) > 0 || ($now - max($ts($t['at']), $ts($t['owner_at'] ?? null), $ts($t['stage_at'] ?? null), $ts($t['session_at'] ?? null)) > 7 * 86400 && (string) ($t['due_on'] ?? '') !== '' && (string) $t['due_on'] < gmdate('Y-m-d')));
    $sec = $closed ? 'done' : ($sg === GaugeTasks::HOLD || $staleEarly ? 'stuck' : ($tier5 ? 'needs' : $grp));
>>>>>>> NEW
<<<<<<< OLD
        '_sug' => $sug, '_state' => $st,
=======
        'sort' => ['id' => $id, 'title' => mb_strtolower((string) ($t['what'] !== '' ? $t['what'] : $t['item'])), 'stage' => $sIdx === false ? -1 : (int) $sIdx, 'role' => mb_strtolower($role), 'area' => mb_strtolower($areaWord), 'age' => $at, 'due' => $due !== '' ? (int) strtotime($due . ' UTC') : PHP_INT_MAX],
        '_sug' => $sug, '_state' => $st,
>>>>>>> NEW
<<<<<<< OLD
    foreach ($out as $s => &$rows) usort($rows, fn ($a, $b) => $s === 'done' ? strtotime($b['at']) <=> strtotime($a['at']) : $rank($a) <=> $rank($b)); unset($rows);
=======
    foreach ($out as $s => &$rows) usort($rows, fn ($a, $b) => $s === 'done' ? $b['sort']['age'] <=> $a['sort']['age'] : $rank($a) <=> $rank($b)); unset($rows);   // done by close time; others by rank
>>>>>>> NEW
<<<<<<< OLD
    $sec = (string) ($in['sec'] ?? 'backlog');
=======
    $sec = (string) ($in['sec'] ?? 'planning');
    $sortKey = (string) ($in['sort'] ?? ''); $dir = (string) ($in['dir'] ?? 'asc') === 'desc' ? -1 : 1;
    if (!in_array($sortKey, ['id', 'title', 'stage', 'role', 'area', 'age', 'due'], true)) $sortKey = '';   // a bad key is ignored
>>>>>>> NEW
<<<<<<< OLD
    $rows = array_values(array_filter($all[$sec] ?? [], $hit));
=======
    $rows = array_values(array_filter($all[$sec] ?? [], $hit));
    if ($sortKey !== '') {   // stable: ties keep their order by position
        $pos = []; foreach ($rows as $i => $r) $pos[(int) $r['id']] = $i;
        usort($rows, fn ($a, $b) => (($a['sort'][$sortKey] <=> $b['sort'][$sortKey]) * $dir) ?: ($pos[(int) $a['id']] <=> $pos[(int) $b['id']]));
    }
>>>>>>> NEW
<<<<<<< OLD
        $h .= '<details class="wq-sec" data-wq-sec="' . $e($k) . '" data-wq-age="' . $e($ageCol) . '"' . ($open ? ' open' : '') . '><summary><span class="wq-tw" aria-hidden="true">▸</span><b>' . $e($name) . '</b> <span class="wq-sn" data-wq-sn="' . $e($k) . '">' . (int) ($cnt[$k] ?? 0) . '</span>
=======
        $h .= '<details class="wq-sec" data-wq-sec="' . $e($k) . '" data-wq-age="' . $e($ageCol) . '"' . ($open ? ' open' : '') . '><summary><span class="wq-tw" aria-hidden="true">▸</span><b>' . $e($name) . '</b> <span class="wq-sn" data-wq-sn="' . $e($k) . '" title="' . $e((int) ($cnt[$k] ?? 0) . ' tickets in ' . $name) . '">' . (int) ($cnt[$k] ?? 0) . '</span>
>>>>>>> NEW

=== website/js/admin-control.js ===
<<<<<<< OLD
  var WQ_EMPTY = { needs: 'Nothing needs your ruling. Only Tier 5 decisions land here; everything else goes to its owner.',
    active: 'No session is working a ticket right now. Ready to run tickets wait below for one.',
    ready: 'Nothing is ready to run. The Project Manager moves a ticket here once its scope gate passes.',
    backlog: 'Nothing waits in the backlog: every open ticket is with a session or ready to run.',
    done: 'Nothing was closed this week yet.' };
=======
  var WQ_EMPTY = { needs: 'Nothing needs your ruling. Only Tier 5 decisions land here; everything else goes to its owner.',
    planning: 'No ticket is in Planning.', building: 'No ticket is in Building.', implementation: 'No ticket is in Implementation.',
    confirmation: 'No ticket is in Confirmation.', stuck: 'Nothing is stuck: no ticket is on hold or stale.',
    done: 'Nothing has been completed or withdrawn yet.' };
  var WQ_COLS = [['Status', ''], ['ID', 'id'], ['Title', 'title'], ['Stage', 'stage'], ['Assigned role', 'role'], ['Area', 'area'], ['Age', 'age'], ['Next action', '']];
>>>>>>> NEW
<<<<<<< OLD
  function wqtQ(sec, more) { var s = sec._wqt, q = { action: 'list', per: 25 }; if (s.q) q.q = s.q;
=======
  function wqtQ(sec, more) { var s = sec._wqt, q = { action: 'list', per: 25 }; if (s.q) q.q = s.q;
    var so = (more && more.sec && s.sort && s.sort[more.sec]) || null; if (so && so.k) { q.sort = so.k; q.dir = so.d; }
>>>>>>> NEW
<<<<<<< OLD
      var cols = ['Status', 'ID', 'Title', 'Stage', 'Assigned role', 'Area', d.getAttribute('data-wq-age') || 'Age', 'Next action'];
      slot.innerHTML = '<table class="wq-t' + (key === 'ready' ? ' compact' : '') + '"><thead><tr>' + cols.map(function (c, i) { return '<th' + (i >= 6 ? ' class="r"' : '') + ' scope="col">' + cbgEsc(c) + '</th>'; }).join('') + '</tr></thead><tbody>'
=======
      var so = (sec._wqt.sort || {})[key] || {}, ageL = d.getAttribute('data-wq-age') || 'Age';
      var th = WQ_COLS.map(function (c, i) {
        var label = i === 6 ? ageL : c[0], on = c[1] && so.k === c[1], aria = on ? (so.d === 'desc' ? 'descending' : 'ascending') : (c[1] ? 'none' : '');
        return '<th' + (i >= 6 ? ' class="r"' : '') + ' scope="col"' + (aria ? ' aria-sort="' + aria + '"' : '') + '>' + (c[1] ? '<button type="button" class="wq-sb" data-wqt-sort="' + c[1] + '" aria-label="Sort by ' + cbgEsc(label) + '">' + cbgEsc(label) + (on ? (so.d === 'desc' ? ' ▼' : ' ▲') : '') + '</button>' : cbgEsc(label)) + '</th>';
      }).join('');
      var sel = '<label class="wq-sortsel" data-wq-cardsort>Sort <select data-wqt-sort-sel="' + key + '"><option value="">Default order</option>' + WQ_COLS.filter(function (c) { return c[1]; }).map(function (c) {
        return ['asc', 'desc'].map(function (dd) { var v = c[1] + ':' + dd; return '<option value="' + v + '"' + (so.k === c[1] && so.d === dd ? ' selected' : '') + '>' + cbgEsc((c[0] === 'Age' ? ageL : c[0]) + (dd === 'asc' ? ' (low to high)' : ' (high to low)')) + '</option>'; }).join(''); }).join('') + '</select></label>';
      slot.innerHTML = sel + '<table class="wq-t' + (key === 'planning' || key === 'building' ? ' compact' : '') + '"><thead><tr>' + th + '</tr></thead><tbody>'
>>>>>>> NEW
<<<<<<< OLD
    if (b.hasAttribute('data-wqt-untag')) {
=======
    if (b.hasAttribute('data-wqt-sort')) { var dsec = b.closest('details.wq-sec'), sk = dsec.getAttribute('data-wq-sec'), cur = (sec._wqt.sort || (sec._wqt.sort = {}))[sk] || {}, kk = b.getAttribute('data-wqt-sort');
      sec._wqt.sort[sk] = { k: kk, d: cur.k === kk && cur.d === 'asc' ? 'desc' : 'asc' }; wqtLoad(sec, sk); return; }
    if (b.hasAttribute('data-wqt-untag')) {
>>>>>>> NEW
<<<<<<< OLD
  document.addEventListener('input', function (e) {
    var q = e.target.closest('#cb-wq [data-wq-q]');
=======
  document.addEventListener('change', function (e) {
    var s = e.target.closest('#cb-wq [data-wqt-sort-sel]'); if (!s) return;
    var sec = s.closest('#cb-wq'), key = s.getAttribute('data-wqt-sort-sel'), p = s.value.split(':');
    (sec._wqt.sort || (sec._wqt.sort = {}))[key] = p[0] ? { k: p[0], d: p[1] || 'asc' } : {}; wqtLoad(sec, key);
  });
  document.addEventListener('input', function (e) {
    var q = e.target.closest('#cb-wq [data-wq-q]');
>>>>>>> NEW
<<<<<<< OLD
    sec._wqt = keep ? { q: keep.q, f: keep.f, sec: {} } : { q: '', f: {}, sec: {} };
=======
    sec._wqt = keep ? { q: keep.q, f: keep.f, sec: {}, sort: keep.sort || {} } : { q: '', f: {}, sec: {}, sort: {} };
>>>>>>> NEW
