PLAN:
Assumes: tv_cb_wq_trow's row keys `_late`, `_stalled`, `_ask`, `_merged`, `_lv`, `_state` are the only inputs that tv_cb_wq_filters tests read, so chips and filters already read one value each (flags() is the one source for `$fl`).
Assumes: QueueTruth::flags is already the single source for late/stalled (no second calc in the page); I only make that explicit in its docblock.
Assumes: the Priority level filter excludes done/withdrawn but not rows in state 'review'. Fix: give every Priority and Status filter one shared "open" test (`tv_cb_wq_isopen`: state not done/withdrawn). 'Under review' is open by that test, so a level count now includes review rows the same way the list does.
Assumes: Consolidated (3rd element true) rows live in $all['done'] and are counted from there; sec rows come per section. The list call already filters `$all[$sec]` through `$hit`, which is the same set the count uses, so I make the counts branch use the same `$hit($r, $g) && test` over the same set.
Assumes: the "N stalled" toolbar count is `status:stalled`, computed in tv_cb_wq_list sec=counts over `$open` via the shared test; I also make that count read the shared open test so it equals the rows the Stalled filter lists. The stalled flag only applies to open rows, so it is already restricted; the shared test makes Late/Stalled/Special request agree.
Not changed: chips never go in the status word (already true: `$status['word']` comes from state, chips from flags); tests and faq.md are written by the apply session, so no faq.md change here.
Limits: the stall times come from PmCommand::stallMinutes via QueueTruth (existing settings); no new number added.

FILES:
app/admin/control-console.php @ 33389f1d7706a4c7

CHANGES:
=== app/admin/control-console.php ===
<<<<<<< OLD
/** The Filters: group => [its name, [value => [label, test]]]. Several groups at once; one value per group. */
function tv_cb_wq_filters(): array
{
    $areas = []; foreach (TV_WQ_AREAS as $k => [$w]) $areas[$k] = [$w, fn ($r) => $r['areaKey'] === $k];
    $levels = []; foreach (QueueTruth::LEVELS as $k => [, $w]) $levels[$k] = [$w, fn ($r) => $r['_lv'] === $k && $r['_state'] !== 'done' && $r['_state'] !== 'withdrawn'];
=======
/** One shared "open" test: a ticket that is not done or withdrawn. Every filter value that means open uses it, so its count and its list agree (#866). */
function tv_cb_wq_isopen(array $r): bool
{
    return $r['_state'] !== 'done' && $r['_state'] !== 'withdrawn';
}

/** The Filters: group => [its name, [value => [label, test]]]. Several groups at once; one value per group. */
function tv_cb_wq_filters(): array
{
    $areas = []; foreach (TV_WQ_AREAS as $k => [$w]) $areas[$k] = [$w, fn ($r) => $r['areaKey'] === $k];
    $levels = []; foreach (QueueTruth::LEVELS as $k => [, $w]) $levels[$k] = [$w, fn ($r) => $r['_lv'] === $k && tv_cb_wq_isopen($r)];
>>>>>>> NEW
=== app/admin/control-console.php ===
<<<<<<< OLD
        'status' => ['Status', ['held' => ['Waiting on…', fn ($r) => $r['_hold']], 'late' => ['Late', fn ($r) => $r['_late']], 'stalled' => ['Stalled', fn ($r) => $r['_stalled']], 'stale' => ['Stale', fn ($r) => $r['_stale']], 'odd' => ['Records disagree', fn ($r) => !empty($r['_odd'])],
            'review' => ['Under review', fn ($r) => $r['_state'] === 'review'], 'ask' => ['Special request', fn ($r) => $r['_ask'] && $r['_state'] !== 'done' && $r['_state'] !== 'withdrawn'], 'merged' => ['Consolidated', fn ($r) => $r['_merged'], true]]],
=======
        'status' => ['Status', ['held' => ['Waiting on…', fn ($r) => $r['_hold'] && tv_cb_wq_isopen($r)], 'late' => ['Late', fn ($r) => $r['_late'] && tv_cb_wq_isopen($r)], 'stalled' => ['Stalled', fn ($r) => $r['_stalled'] && tv_cb_wq_isopen($r)], 'stale' => ['Stale', fn ($r) => $r['_stale'] && tv_cb_wq_isopen($r)], 'odd' => ['Records disagree', fn ($r) => !empty($r['_odd'])],
            'review' => ['Under review', fn ($r) => $r['_state'] === 'review'], 'ask' => ['Special request', fn ($r) => $r['_ask'] && tv_cb_wq_isopen($r)], 'merged' => ['Consolidated', fn ($r) => $r['_merged'], true]]],
>>>>>>> NEW
=== app/admin/control-console.php ===
<<<<<<< OLD
        foreach ($F as $g => [, $opts]) foreach ($opts as $v => $o) $c[$g . ':' . $v] = count(array_filter(!empty($o[2]) ? $all['done'] : $open, fn ($r) => $hit($r, $g) && ($o[1])($r)));
=======
        // each filter's count reads the same set and the same $hit/test as the rows it lists (Consolidated from $all['done'], the rest from the open rows)
        foreach ($F as $g => [, $opts]) foreach ($opts as $v => $o) $c[$g . ':' . $v] = count(array_filter(!empty($o[2]) ? $all['done'] : $open, fn ($r) => $hit($r, $g) && ($o[1])($r)));
>>>>>>> NEW
