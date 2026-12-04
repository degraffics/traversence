<?php // EXCERPT of sync-app/admin/control-console.php lines 1378-2300 and 2445-2520 (Sync 2026-12-04 00:39 UTC)
function tv_cb_wq_places(PDO $pdo, array $tasks): array
{
    $p = [];
    try { foreach (ControlGauges::development($pdo) as $g) $p['dev:' . $g['id']] = ['Development gauges', (string) ($g['title'] ?? $g['id'])]; } catch (Throwable $x) {}
    try { foreach (ControlGauges::runtime($pdo) as $g) $p['rt:' . $g['id']] = ['Runtime gauges', (string) ($g['title'] ?? $g['id'])]; } catch (Throwable $x) {}
    $p['rt:' . ControlGauges::QUEUE['id']] = ['Runtime gauges', ControlGauges::QUEUE['title']];
    foreach ($tasks as $t) { $g = (string) $t['gauge'];
        if (!isset($p[$g]) && str_starts_with($g, 'area:')) $p[$g] = ['Areas', ucfirst(str_replace('-', ' ', substr($g, 5)))]; }
    return $p;
}

function tv_cb_wq_row(array $t, array $places, bool $grouped = false): string
{
    $e = 'tv_w_e'; $id = (int) $t['id']; $st = (string) $t['state'];
    $place = $places[(string) $t['gauge']][1] ?? (string) $t['gauge'];
    $what = (string) ($t['what'] !== '' ? $t['what'] : $t['item']);
    $when = fn ($d, $tz = '') => '<time datetime="' . $e(gmdate('c', (int) strtotime($d . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($d . ' UTC'))) . ' UTC</time>';
    $pill = ['open' => ['Open', 'n'], 'taken' => ['Taken', 'a'], 'fixing' => ['Being fixed', 'r'], 'late' => ['Late', 'late'], 'done' => ['Done', 'g'], 'withdrawn' => ['Withdrawn', 'w'], 'waiting' => ['Waiting for you', 'late']][$st];
    $owner = (string) $t['owner_now']; $rel = (string) $t['rel_now'];
    // its due date (decisions/0181 §2's note of 2026-12-02): a day, shown as the day it is; late once it has passed
    $due = (string) ($t['due_on'] ?? ''); $dueW = $due !== '' ? '<time datetime="' . $e($due) . '">' . $e(gmdate('M j, Y', (int) strtotime($due . ' 00:00 UTC'))) . '</time>' : '';
    $line = [
        'waiting' => 'A Founder ruling (Tier 5) only the Founder gives: its brief is ready. Open it to answer (it\'s in the daily summary too).',
        'open' => $due !== '' ? 'Nobody has it yet · due <b>' . $dueW . '</b> · added ' . $when($t['at'], (string) $t['tz']) . '.' : 'Nobody has it yet · added ' . $when($t['at'], (string) $t['tz']) . '. Late if nobody takes it within a day.',
        'late' => $due !== '' ? 'Was due <b>' . $dueW . '</b>' . ($owner !== '' ? ' · with ' . $e($owner) : ' · nobody has it') . ' · added ' . $when($t['at'], (string) $t['tz']) . '.' : 'Nobody has taken it · added ' . $when($t['at'], (string) $t['tz']) . ', over a day ago.',
        'taken' => 'With ' . $e($owner) . ((string) ($t['session'] ?? '') !== '' ? ', worked by ' . $e((string) $t['session']) : '') . ($t['owner_at'] ? ' since ' . $when($t['owner_at']) : '') . ($due !== '' ? ' · due <b>' . $dueW . '</b>' : '') . '. It\'s being fixed once its release is named.',
        'fixing' => 'Being fixed in <b>' . $e($rel) . '</b>' . ($owner !== '' ? ' by ' . $e($owner) : '') . ($due !== '' ? ' · due <b>' . $dueW . '</b>' : '') . '. Done by itself when that release is live.',
        'done' => $e((string) ($t['done_how'] ?: 'Done: its check passed')) . ', ' . $when((string) $t['cleared_at']) . '.',
        'withdrawn' => $e((string) $t['done_how']) . ', ' . $when((string) $t['undone_at']) . '.',
    ][$st];
    $closed = in_array($st, ['done', 'withdrawn'], true);
    $ic = fn ($act, $icon, $title, $extra = '') => '<button type="button" class="cbg-ic" data-wq="' . $act . '" title="' . $e($title) . '" aria-label="' . $e($title) . '"' . $extra . '>' . tv_icon($icon, 'cbg-svg') . '</button>';
    $acts = '';
    if (!$closed) {
        $acts .= in_array($st, ['open', 'late'], true) ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wq="take">Take it</button>'
            : ($st === 'taken' ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wq="rel">Name its release</button>' : '');
        $acts .= $ic('edit', 'pen', 'Edit task #' . $id . ': ' . $what);
    }
    $acts .= $ic('hist', 'clock', 'History of task #' . $id);
    if (!$closed) {
        $g = fn ($act, $label, $why = '') => '<button type="button" role="menuitem" data-wq="' . $act . '"' . ($why !== '' ? ' disabled title="' . $e($why) . '"' : '') . '>' . $e($label) . ($why !== '' ? '<small>' . $e($why) . '</small>' : '') . '</button>';
        $more = [$g('take', 'Take it', in_array($st, ['taken', 'fixing'], true) ? 'It\'s with ' . $owner . ': Move it instead' : ''),
            $g('move', 'Move to a session…'), $g('rel', $st === 'fixing' ? 'Change its release…' : 'Name its release…'), $g('withdraw', 'Withdraw, with a reason…')];
        // Hand off to another lane (decisions/0180 R2: Tier 3, so the lane's manager, an executive above it, or the Founder)
        if (!empty($GLOBALS['tv_wq_lanes'])) $more[] = $g('handoff', 'Hand off to another lane…', !empty($GLOBALS['tv_wq_founder']) ? '' : 'Only its lane manager, an executive above that lane, or the Founder hands it off (decisions/0180 §1: Tier 3)');
        // Give it to the Team (the session manager's ruling, 2026-11-25): a person decides which of their tasks agents work
        foreach ((array) ($GLOBALS['tv_wq_team'] ?? []) as [$rname, $why]) $more[] = '<button type="button" role="menuitem" data-wq="team" data-owner="' . $e('system · ' . $rname) . '"' . ($why !== '' || $owner === 'system · ' . $rname ? ' disabled title="' . $e($why !== '' ? $why : 'It\'s with it already') . '"' : '') . '>' . $e('Give it to the Team: ' . $rname) . ($why !== '' ? '<small>' . $e($why) . '</small>' : '') . '</button>';
        $acts .= '<span class="akt-rm cbg-rm"><button type="button" class="akt-rmb" data-cbg-rm aria-haspopup="menu" aria-expanded="false" aria-label="' . $e('More for task #' . $id) . '" title="' . $e('More for task #' . $id) . '">⋯</button><span class="akt-rml" role="menu" hidden>' . implode('', $more) . '</span></span>';
    }
    $src = trim((string) $t['source']);
    // its type and stage (Piece 2, handoffs/piece2-team.md §4.1): the type a quiet tag, the stage with what it needs next
    $tk = (string) ($t['ticket'] ?? 'work') ?: 'work'; $sg = (string) ($t['stage'] ?? '');
    $sgName = GaugeTasks::stagesOf($tk)[$sg][0] ?? '';
    $need = ''; if ($sgName !== '' && !$closed && $st !== 'waiting' && !empty($t['_gate'])) $need = ' · needs ' . $t['_gate'][0];
    $stg = $sgName !== '' && $st !== 'waiting' ? '<span class="wq-stg" title="' . $e('Stage: ' . $sgName) . '">' . $e($sgName) . $e($need) . '</span>' : '';
    // the Project Manager's dispatch (Jason, 2026-12-03 §1; QueueDispatch): Ready to Run, or held at Planning with its exact reason
    $bd = null; if (!$closed && class_exists('QueueDispatch')) $bd = QueueDispatch::badge($t);
    $badge = $bd ? '<span class="wq-hb ' . ($bd[0] === 'Held' ? 'wq-hb-h' : 'wq-hb-r') . '" title="' . $e($bd[1]) . '">' . $e($bd[0]) . '</span>' : '';
    $ag = (array) ($t['_agent'] ?? []); $agw = array_filter([!empty($ag['found']) ? 'Found by the audit' : '', !empty($ag['sug']) ? $ag['sug'] . ' suggestion' . ($ag['sug'] === 1 ? '' : 's') : '', !empty($ag['flag']) ? 'Words suggest a high-risk territory: a person checks' : '']);
    return '<li class="wq-it wq-' . $e($st) . '" id="wq-' . $id . '" data-wq-id="' . $id . '" data-wq-st="' . $e($st) . '" data-wq-tk="' . $e($tk) . '" data-wq-lane="' . $e((string) ($t['_lane'] ?? '')) . '" data-wq-stage="' . $e($sg) . '" data-wq-agent="' . (!empty($ag['found']) ? 'found ' : '') . (!empty($ag['sug']) ? 'suggest ' : '') . (!empty($ag['flag']) ? 'flag' : '') . '" data-gauge="' . $e($t['gauge']) . '" data-what="' . $e($what) . '" data-why="' . $e((string) $t['why']) . '" data-source="' . $e($src) . '">'
        . '<div class="wq-h"><span class="wq-tk">' . $e(GaugeTasks::TICKETS[$tk][0]) . '</span>' . (($ln = (string) ($t['_lane'] ?? '')) !== '' ? '<span class="wq-lane" title="' . $e('Its lane: ' . (array_column((array) ($GLOBALS['tv_wq_lanes'] ?? []), 1, 0)[$ln] ?? $ln) . ' (decisions/0180 §5)') . '">' . $e(array_column((array) ($GLOBALS['tv_wq_lanes'] ?? []), 1, 0)[$ln] ?? $ln) . '</span>' : '') . '<span class="wq-pill wq-p-' . $pill[1] . '">' . $pill[0] . '</span>' . $stg . $badge . ((int) ($t['priority'] ?? 0) ? '<span class="wq-pri" title="' . $e(GaugeTasks::PRIORITY[(int) $t['priority']][0] . ': ' . GaugeTasks::PRIORITY[(int) $t['priority']][1]) . '">P' . (int) $t['priority'] . '</span>' : '')
        . '<button type="button" class="wq-nm wq-go" data-wq="page" title="' . $e('Open task #' . $id . ': its scope, priority and steps') . '">' . $e($what) . '</button><span class="wq-acts">' . $acts . '</span></div>'
        . ($agw ? '<p class="wq-ag">' . $e(implode(' · ', $agw)) . '</p>' : '')
        . ($bd && $bd[0] === 'Held' ? '<p class="wq-hold"><b>Held:</b> ' . $e($bd[1]) . '</p>' : '')
        . '<p class="wq-meta">#' . $id . ' · ' . $e($place) . (!$t['task'] ? ' · a fix request from its gauge' : '') . ($t['n_steps'] ?? 0 ? ' · ' . (int) $t['n_done'] . ' of ' . (int) $t['n_steps'] . ' steps confirmed' : '') . (!empty($t['adrs']) ? ' · decisions ' . $e(implode(', ', $t['adrs'])) : '') . '</p>'
        . (trim((string) ($t['goal'] ?? '')) !== '' ? '<p class="wq-goal"><b>Goal:</b> ' . $e(mb_strimwidth(trim((string) $t['goal']), 0, 160, '…')) . '</p>' : '')
        . (trim((string) ($t['handoff'] ?? '')) !== '' ? '<p class="wq-goal"><b>Handed off:</b> ' . $e(mb_strimwidth(trim((string) $t['handoff']), 0, 200, '…')) . '</p>' : '')
        . ($grouped ? '' : '<p class="wq-st">' . $line . '</p>')
        . '<details class="wq-ws"><summary>Why and source</summary>'
        . ((string) $t['why'] !== '' ? '<p class="wq-why"><b>Why:</b> ' . $e((string) $t['why']) . '</p>' : '')
        . ($src !== '' ? '<p class="wq-src"><b>Source:</b> ' . $e($src) . '</p>' : '<p class="wq-src"><b>Source:</b> not given (✎ to add it)</p>') . '</details>'
        . '<div class="wq-slot"></div></li>';
}

/**
 * A ticket's stages (Piece 2, handoffs/piece2-team.md §4.2; Jason's four stages, approved 2026-11-25): the strip with where it
 * is, what moves it on in words, one button for the next move a person makes (greyed with what it needs), ✎ to send it back
 * a stage with a reason. Stages the system moves by their own check say so; nothing here claims a move it didn't check.
 */
function tv_cb_wq_stages(PDO $pdo, array $r, bool $closed): string
{
    $e = 'tv_w_e'; $tk = (string) ($r['ticket'] ?? 'work') ?: 'work'; $sg = (string) ($r['stage'] ?? '');
    $st = GaugeTasks::stagesOf($tk); $keys = array_keys($st);
    if ($sg === '' || !isset($st[$sg])) return '';
    $i = array_search($sg, $keys, true);
    $h = '<ol class="wqp-strip" aria-label="' . $e(GaugeTasks::TICKETS[$tk][0] . ' ticket, stage ' . ($i + 1) . ' of ' . count($keys)) . '">';
    foreach ($keys as $j => $k) $h .= '<li class="' . ($closed || $j < $i ? 'wqp-sd' : ($j === $i ? 'wqp-sn' : '')) . '"' . ($j === $i && !$closed ? ' aria-current="step"' : '') . '>' . $e($st[$k][0]) . '</li>';
    $h .= '</ol>';
    $fl = (string) ($r['flag'] ?? '');
    if ($fl !== '' && !$closed) $h .= '<div class="wqp-flag"><p data-tv-status="info" data-tv-label="A person checks:">Words suggest a high-risk territory (' . $e(GaugeTasks::BOUNDARIES[$fl] ?? $fl) . '), but nothing it touches is in that area. It stays Tier ' . (int) ($r['tier'] ?? 2) . ' until a person checks.</p>'
        . '<button type="button" class="cbg-b cbg-sm" data-wqp="flag" data-v="tier2">It\'s Tier ' . (int) ($r['tier'] ?? 2) . '</button><button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="flag" data-v="tier5">It\'s a Founder ruling' . ($tk === 'work' ? ': open its Resolution' : '') . '</button></div>';
    if ($closed) return $h;
    $next = GaugeTasks::nextStage($tk, $sg); $miss = GaugeTasks::gate($pdo, $r);
    $byPerson = ($tk === 'work' && in_array($sg, ['planning', 'building'], true)) || ($tk === 'resolution' && $sg === 'brief');
    $words = $next === '' ? 'Its last stage: ' . $st[$sg][1] . '.' : ($byPerson
        ? ($miss ? '<b>To move to ' . $e($st[$next][0]) . ':</b> ' . $e(implode(', ', $miss)) . '.' : '<b>Ready to move to ' . $e($st[$next][0]) . '.</b>')
        : '<b>Next, ' . $e($st[$next][0]) . ':</b> once ' . $e(implode(', ', $miss)) . '.');
    $h .= '<div class="wqp-gate"><p data-tv-status="info" data-tv-label="Next:">' . $words . '</p>';
    if ($byPerson && $next !== '') {
        $label = $tk === 'resolution' ? 'Send to the Founder' : 'Move to ' . $st[$next][0];
        $h .= '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="' . ($tk === 'resolution' ? 'send' : 'move') . '" data-to="' . $e($next) . '"' . ($miss ? ' disabled title="' . $e('It needs ' . implode(', ', $miss) . ' first') . '"' : '') . '>' . $e($label) . '</button>';
    }
    if ($i > 0) $h .= '<button type="button" class="cbg-ic" data-wqp="back" data-stages="' . $e(json_encode(array_map(fn ($k) => [$k, $st[$k][0]], array_slice($keys, 0, $i)))) . '" title="' . $e('Move task #' . $r['id'] . ' back a stage, with a reason') . '" aria-label="' . $e('Move task #' . $r['id'] . ' back a stage, with a reason') . '">' . tv_icon('pen', 'cbg-svg') . '</button>';
    return $h . '</div>';
}

/**
 * A Resolution ticket's Decision Brief (decisions/0179 rule 3; Jason's Q3 A, 2026-11-25): The Decision, Why it needs you,
 * Options A and B with pros, cons and the recommendation, Impact if delayed, and Cost. Each field ✎ Edit with History while
 * it's a draft; Send to the Founder once it's whole. Waiting: Choose A, Choose B or Answer in my words, on the page (never a
 * pop-up; the same answer can come back through the session manager from the daily summary). Decided: who, when, and the
 * precedent ticket that records it.
 */
function tv_cb_wq_brief(PDO $pdo, array $r, bool $closed): string
{
    $e = 'tv_w_e'; $id = (int) $r['id']; $b = GaugeTasks::brief($pdo, $id) ?? []; $sg = (string) $r['stage'];
    $draft = $sg === 'brief' && !$closed;
    $ic = fn ($k, $lb, $v) => $draft ? '<button type="button" class="cbg-ic" data-wqp="edit" data-brief="1" data-f="' . $e($k) . '" data-v="' . $e($v) . '" data-l="' . $e($lb) . '" title="' . $e('Edit ' . strtolower($lb)) . '" aria-label="' . $e('Edit ' . strtolower($lb)) . '">' . tv_icon('pen', 'cbg-svg') . '</button>' : '';
    $val = function (string $k) use ($b, $e) { $v = trim((string) ($b[$k] ?? '')); return $v !== '' ? '<span class="wqp-v">' . nl2br($e($v)) . '</span>' : '<span class="wqp-none">Not set yet</span>'; };
    $f = fn ($k, $short = '') => '<div class="wqp-f" data-wqp-f="' . $k . '"><dt>' . $e($short !== '' ? $short : GaugeTasks::BRIEF[$k][0]) . '</dt><dd>' . $val($k) . $ic($k, GaugeTasks::BRIEF[$k][0], (string) ($b[$k] ?? '')) . '</dd></div>';   // inside an option's box, its fields say only "The option", "Pros", "Cons"
    $h = '<h4 class="wqp-h">Decision Brief <small>' . ($sg === 'brief' ? 'a draft' : ($sg === 'waiting' ? 'with the Founder' : 'decided')) . '</small></h4><dl class="wqp-scope">' . $f('decision') . $f('why_you');
    $bd = (string) ($b['boundary'] ?? '');
    $h .= '<div class="wqp-f" data-wqp-f="boundary"><dt>Its high-risk territory</dt><dd>' . ($bd !== '' ? '<span class="wqp-v">' . $e(GaugeTasks::BOUNDARIES[$bd] ?? $bd) . '</span>' : '<span class="wqp-none">Not set yet · which line it crosses (decisions/0179)</span>')
        . ($draft ? '<button type="button" class="cbg-ic" data-wqp="bchoose" data-f="boundary" data-v="' . $e($bd) . '" data-opts="' . $e(json_encode(array_map(fn ($k, $v) => [$k, $v], array_keys(GaugeTasks::BOUNDARIES), GaugeTasks::BOUNDARIES))) . '" data-l="Its high-risk territory" title="Edit its high-risk territory" aria-label="Edit its high-risk territory">' . tv_icon('pen', 'cbg-svg') . '</button>' : '') . '</dd></div></dl>';
    $rec = (string) ($b['recommend'] ?? '');
    $opt = function (string $x) use ($b, $e, $rec, $f) {
        return '<div' . ($rec === $x ? ' class="wqp-rec"' : '') . '><b>Option ' . strtoupper($x) . '</b>' . ($rec === $x ? ' <span class="wqp-tag">Recommended</span>' : '') . '<dl>' . $f($x . '_text', 'The option') . $f($x . '_pros', 'Pros') . $f($x . '_cons', 'Cons') . '</dl></div>';
    };
    $h .= '<div class="wqp-opt">' . $opt('a') . $opt('b') . '</div>';
    $h .= '<dl class="wqp-scope"><div class="wqp-f" data-wqp-f="recommend"><dt>Recommended</dt><dd>' . ($rec !== '' ? '<span class="wqp-v">Option ' . strtoupper($rec) . '</span>' : '<span class="wqp-none">Not set yet</span>')
        . ($draft ? '<button type="button" class="cbg-ic" data-wqp="bchoose" data-f="recommend" data-v="' . $e($rec) . '" data-opts="' . $e(json_encode([['a', 'Option A'], ['b', 'Option B']])) . '" data-l="Recommended" title="Edit the recommendation" aria-label="Edit the recommendation">' . tv_icon('pen', 'cbg-svg') . '</button>' : '') . '</dd></div>'
        . $f('delay_impact') . $f('cost') . '</dl>';
    if ($sg === 'waiting' && !$closed) {
        require_once __DIR__ . '/Access.php';
        $no = Access::isFounder() ? '' : ' disabled title="Only the Founder gives a Founder ruling, signed in with the Founder\'s own login (decisions/0179). It\'s in the daily summary for them."';
        $lab = fn ($x) => 'Choose ' . strtoupper($x) . ($rec === $x ? ' (recommended)' : '');
        $order = $rec === 'b' ? ['b', 'a'] : ['a', 'b'];
        $h .= '<div class="wqp-ans">' . implode('', array_map(fn ($x) => '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="ans" data-a="' . $x . '"' . $no . '>' . $e($lab($x)) . '</button>', $order))
            . '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="answords"' . $no . '>Answer in my words</button></div>';
    }
    if ($sg === 'decided' || ($closed && ($b['answer'] ?? '') !== '')) {
        $a = (string) ($b['answer'] ?? ''); $w = $a === 'o' ? 'in their words: ' . (string) $b['answer_words'] : 'Option ' . strtoupper($a);
        $tz = (string) ($b['answer_tz'] ?? '');
        $at = $b['answered_at'] ? '<time datetime="' . $e(gmdate('c', (int) strtotime($b['answered_at'] . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($b['answered_at'] . ' UTC'))) . ' UTC</time>' : '';
        $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE parent_id = ? ORDER BY id LIMIT 1"); $st->execute([(int) $r['id']]); $pid = (int) $st->fetchColumn();
        $h .= '<p data-tv-status="ok" data-tv-label="Decided:"><b>Decided:</b> ' . $e($w) . ' · ' . $e((string) $b['answered_by']) . ', ' . $at . '.' . ($pid ? ' Task #' . $pid . ' records it as precedent; this one closes when that\'s done.' : '') . '</p>';
        if (!$closed) $h .= '<div class="wqp-ans"><button type="button" class="cbg-ic" data-wqp="answords" data-edit="1" title="Correct the answer (kept in its History)" aria-label="Correct the answer (kept in its History)">' . tv_icon('pen', 'cbg-svg') . '</button><small>Correct the answer while its precedent isn\'t recorded</small></div>';
    }
    return $h;
}

/**
 * Today's batch (decisions/0179 rule 1; Piece 2, P2-5; piece2-team.md §4.4): the session manager's daily summary as it wrote it
 * (gauges.json's "batch", from its file), each release with what it changes, why, its decision, its checks on staging and its
 * way back, and the tickets it serves; the Founder rulings waiting are counted with it. Approve the batch is the Founder's,
 * recorded as an approval (GaugeTasks::approve, kind batch) that reaches the session manager in the hourly report. Shown only
 * when there's a batch or a decision waiting.
 */
function tv_cb_wq_batch(PDO $pdo, array $active): string
{
    $e = 'tv_w_e';
    $b = []; try { $b = ControlGauges::latestBatch($pdo); } catch (Throwable $x) {}   // today's, or the latest while it waits for its OK
    $waits = array_values(array_filter($active, fn ($t) => $t['state'] === 'waiting')); $wait = count($waits);
    $lines = (array) ($b['lines'] ?? []); $date = (string) ($b['date'] ?? '');
    if (!$lines) { $b = []; $date = ''; }   // a batch with nothing in it is no batch: never an old day's empty one shown as news (2026-12-02: "The latest batch (Nov 27): Nothing in it")
    $live = $lines ? ControlGauges::batchLive($pdo, $lines) : []; $allLive = $lines && count($live) === count($lines);   // approved in chat and sent: it says so, never Approve again
    $head = ($b ? ($allLive ? 'Every release in it is live' : ($lines ? (count($lines) - count($live)) . ' release' . (count($lines) - count($live) === 1 ? '' : 's') . ' in it not live yet' : 'Nothing in it')) : 'No batch from the session manager today') . ($wait ? ' · ' . $wait . ' decision' . ($wait === 1 ? '' : 's') . ' waiting for you' : '');
    $h = '<div class="wq-batch"><p data-tv-status="' . ($allLive && !$wait ? 'ok' : ($lines || $wait ? 'bad' : 'info')) . '" data-tv-keep data-tv-label="' . ($date !== '' && $date !== gmdate('Y-m-d') ? 'The latest batch' : 'Today\'s batch') . ($date !== '' ? ' (' . $e(date('M j', (int) strtotime($date))) . ')' : '') . ':">' . $e($head) . '</p>';   // it carries the day's tasks: no × (CLAUDE.md, lines that carry tasks)
    if ($waits) {   // the Founder rulings waiting, first (decisions/0180: Tier 5 always comes to the Founder)
        $h .= '<ul class="wq-bl wq-bw">';
        foreach ($waits as $t) $h .= '<li><b>Decision for you</b> · <a href="#wq-' . (int) $t['id'] . '" class="wq-btk">#' . (int) $t['id'] . '</a> ' . $e((string) $t['what']) . '</li>';
        $h .= '</ul>';
    }
    if ($lines) {
        $h .= '<ol class="wq-bl">';
        foreach ($lines as $l) {
            $tk = implode(' ', array_map(fn ($id) => '<a href="#wq-' . (int) $id . '" class="wq-btk">#' . (int) $id . '</a>', (array) $l['tickets']));
            $h .= '<li><b>' . $e($l['release']) . '</b>' . (isset($live[$l['release']]) ? ' <span class="wq-blive">Live as #' . (int) $live[$l['release']] . '</span>' : '') . ' · ' . $e($l['what']) . ($l['why'] !== '' ? '<br><small><b>Why:</b> ' . $e($l['why']) . ($l['decision'] !== '' ? ' · <b>Decision:</b> ' . $e($l['decision']) : '') . '</small>' : '')
                . ($l['checks'] !== '' || $l['way_back'] !== '' ? '<br><small>' . ($l['checks'] !== '' ? '<b>Checks on staging:</b> ' . $e($l['checks']) : '') . ($l['way_back'] !== '' ? ' · <b>Way back:</b> ' . $e($l['way_back']) : '') . '</small>' : '')
                . ($tk !== '' ? '<br><small>Tickets: ' . $tk . '</small>' : '') . '</li>';
        }
        $h .= '</ol>';
        $ap = GaugeTasks::approvals($pdo)['area:batch-' . $date]['batch'] ?? null;
        if (!$ap && $allLive) $h .= '';   // nothing to approve: every release in it went live (approved in chat)
        elseif ($ap) $h .= '<p data-tv-status="ok" data-tv-label="Approved:"><b>Approved</b> by ' . $e($ap['who']) . ', <time datetime="' . $e(gmdate('c', (int) strtotime($ap['at'] . ' UTC'))) . '" data-tv-time' . ($ap['tz'] !== '' ? ' data-tz="' . $e($ap['tz']) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($ap['at'] . ' UTC'))) . ' UTC</time>. The session manager has it at the next hourly report; each release then goes live through its own session.</p>';
        else {
            require_once __DIR__ . '/Access.php'; $f = Access::isFounder();
            $h .= '<div class="cbg-acts"><button type="button" class="cbg-b cbg-sm cbg-o" data-wq="batchok" data-date="' . $e($date) . '" data-value="' . $e(implode(', ', array_map(fn ($l) => $l['release'], $lines))) . '"' . ($f ? '' : ' disabled title="Only the Founder approves the batch: it holds only data changes that take content off the site (decisions/0179, 2026-11-28)"') . '>Approve the batch</button>'
                . '<small>A release goes live once its checks pass; only a data change that takes content off the site (a data_reason migration) or a high-risk Tier 4 review waits for you. Or reply to the daily summary\'s email.</small></div>';
        }
    }
    // rule 2 (decisions/0179; Piece 3, P3-3; Jason's Tier 2 ruling, 2026-11-25): what went live today by itself (Tier 1 or 2), each with its Undo (Roll back)
    try {
        $alone = $pdo->query("SELECT id, title, zip_name, log, state FROM site_releases WHERE live_at >= UTC_DATE() AND log LIKE '%Published alone (%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $x) { $alone = []; }
    if ($alone) {
        require_once __DIR__ . '/../lib/Releases.php'; $canBack = Releases::can('releases.rollback');
        $h .= '<p class="wq-bp"><b>Published alone today (Tier 1 and Tier 2, and agents\' backend releases):</b></p><ul class="wq-bl">';
        foreach ($alone as $a) {
            $k = preg_match('/Published alone \((?:low-risk: ([a-z_]+)|(Tier 2)|(agent, backend))\)/', (string) $a['log'], $m) ? (($m[1] ?? '') !== '' ? $m[1] : (($m[3] ?? '') !== '' ? 'an agent, backend' : 'Tier 2')) : '';
            $h .= '<li><b>#' . (int) $a['id'] . ' ' . $e((string) ($a['title'] ?: $a['zip_name'])) . '</b> · ' . $e($k) . ' · '
                . ($a['state'] === 'rolled_back' ? 'undone (rolled back)' : '<button type="button" class="cbg-b cbg-sm" data-wq="relback" data-id="' . (int) $a['id'] . '"' . ($canBack[0] ? '' : ' disabled title="' . $e($canBack[1]) . '"') . '>Undo</button>') . '</li>';
        }
        $h .= '</ul>';
    }
    return $h . '</div>';
}

/**
 * A ticket's build brief and the Team's runs on it (Piece 2, P2-3; handoffs/piece2-team.md §4.2, §5): each run a line (who,
 * what it did, when) with Undo where it did something, said as undone once undone; a proposal's words with Accept (applied as
 * an Edit, History kept) and Dismiss. Runs happen on staging only, so on live this shows only what Publish carried.
 */
function tv_cb_wq_runs(PDO $pdo, array $r, bool $closed): string
{
    $e = 'tv_w_e'; $h = '';
    if (trim((string) ($r['build_brief'] ?? '')) !== '') {   // where it goes: the session manager, a build session, or the Founder at the fence (P3-6)
        $bto = 'session manager'; $front = []; try { require_once __DIR__ . '/../lib/TeamRunner.php'; $bto = TeamRunner::briefFor($pdo, $r); if ($bto === 'founder') $front = TeamRunner::frontOf($pdo, $r); } catch (Throwable $x) {}
        $h .= '<h4 class="wqp-h">Build brief <small>' . $e($bto === 'build' ? 'with a build session (the hourly report)' : ($bto === 'founder' ? 'waiting for you' : 'with the session manager (the hourly report)')) . '</small></h4>';
        if ($bto === 'founder') $h .= '<p data-tv-status="info" data-tv-keep data-tv-label="Front end: waiting for you:">It reaches a page a visitor, member or business sees, and agents work on the backend only for now (System Configuration → Team, <a href="/admin/config/team#tm-reach">How far Implementation reaches</a>). ' . $e($front ? 'It reaches: ' . mb_substr(implode(', ', $front), 0, 300) . '.' : 'A build was refused at the fence.') . '</p>';
        $h .= '<div class="wqp-f"><span class="wqp-v">' . nl2br($e((string) $r['build_brief'])) . '</span></div>';
    }
    if (!is_file(__DIR__ . '/../lib/TeamRunner.php')) return $h;
    require_once __DIR__ . '/../lib/TeamRunner.php';
    $runs = TeamRunner::runs($pdo, (int) $r['id']); if (!$runs) return $h;
    $names = TeamRoster::names($pdo);   // retired roles too: a past run still names who did it
    $h .= '<h4 class="wqp-h">The Team\'s runs <small>on staging · each one step, logged</small></h4><ol class="wqp-runs">';
    foreach ($runs as $u) {
        $at = '<time datetime="' . $e(gmdate('c', (int) strtotime($u['at'] . ' UTC'))) . '" data-tv-time>' . $e(gmdate('M j, H:i', (int) strtotime($u['at'] . ' UTC'))) . ' UTC</time>';
        $who = 'system · ' . ($names[$u['role']] ?? $u['role']);
        $what = in_array($u['state'], ['done', 'proposed'], true) ? (string) $u['did'] : ucfirst((string) $u['state']) . ': ' . (string) $u['why'];
        $h .= '<li class="wqp-run" data-rid="' . (int) $u['id'] . '"><div class="wqp-rh"><span><b>' . $e($who) . '</b> · ' . $e($what) . ' · ' . $at . '</span>';
        if ($u['state'] === 'done' && $u['undone_at'] === null && !$closed) $h .= '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="runundo" title="' . $e('Undo run #' . $u['id'] . ': ' . $u['undo_how']) . '">Undo</button>';
        $h .= '</div>';
        if ($u['undone_at'] !== null) $h .= '<p class="wqp-none">' . ($u['state'] === 'proposed' ? 'Dismissed' : 'Undone') . ' by ' . $e((string) $u['undone_by']) . '.</p>';
        if ($u['state'] === 'proposed') {
            $p = json_decode((string) $u['proposal'], true) ?: [];
            foreach ($p as $k => $v) $h .= '<p><b>' . $e(GaugeTasks::BRIEF[$k][0] ?? $k) . ':</b> ' . $e((string) $v) . '</p>';
            if ($u['settled_at'] === null && !$closed) $h .= '<div class="cbg-acts"><button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="runaccept">Accept</button><button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="rundismiss">Dismiss</button></div>';
            elseif ($u['undone_at'] === null) $h .= '<p class="wqp-ok">Accepted by ' . $e((string) $u['settled_by']) . '.</p>';
        }
        $h .= '</li>';
    }
    return $h . '</ol>';
}

/**
 * A Work queue task's own page, in the board's side panel (Jason, 2026-11-24: "Each task must open and allow me to scope and
 * set priorities and work that needs to be done"; "I need to be able to scope the tasks from the queue, so scope editor"):
 * its scope (goal, in scope, out of scope, done when), its priority and its steps, each see → do → confirm. Every field is
 * ✎ Edit with its History (CLAUDE.md "Edit or Undo"); nothing here has Undo. Fetched as the panel opens (?wqtask=<id>).
 */
function tv_cb_wq_page(PDO $pdo, int $id): string
{
    $e = 'tv_w_e';
    $h = '<div id="cb"><div id="cb-wqp">';
    require_once __DIR__ . '/../lib/GaugeTasks.php';
    $r = GaugeTasks::task($pdo, $id);
    if (!$r) return $h . '<p data-tv-status="info" data-tv-label="Not found:">Task #' . $id . ' isn\'t in the queue: it may have been a gauge\'s approval, not a task. Close this and pick it again from the list.</p></div></div>';
    $q = null; foreach (GaugeTasks::queue($pdo) as $t) if ((int) $t['id'] === $id) $q = $t;
    $st = $q['state'] ?? ($r['undone_at'] !== null ? 'withdrawn' : 'done');
    $closed = in_array($st, ['done', 'withdrawn'], true);
    $pill = ['open' => ['Open', 'n'], 'taken' => ['Taken', 'a'], 'fixing' => ['Being fixed', 'r'], 'late' => ['Late', 'late'], 'done' => ['Done', 'g'], 'withdrawn' => ['Withdrawn', 'w'], 'waiting' => ['Waiting for you', 'late']][$st];
    $when = fn ($d, $tz = '') => '<time datetime="' . $e(gmdate('c', (int) strtotime($d . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($d . ' UTC'))) . ' UTC</time>';
    $what = (string) ($r['what'] !== '' ? $r['what'] : $r['item']);
    $line = ['waiting' => 'A Founder ruling (Tier 5) only the Founder gives. Answer below, or in reply to the daily summary.', 'open' => 'Nobody has it yet.', 'late' => 'Nobody has taken it, over a day old.', 'taken' => 'With ' . $e((string) ($q['owner_now'] ?? '')) . '.',
        'fixing' => 'Being fixed in <b>' . $e((string) ($q['rel_now'] ?? '')) . '</b>. Done by itself when that release is live.',
        'done' => $e((string) ($r['done_how'] ?: 'Done')) . ($r['cleared_at'] ? ', ' . $when((string) $r['cleared_at']) : '') . '.',
        'withdrawn' => $e((string) $r['done_how']) . ($r['undone_at'] ? ', ' . $when((string) $r['undone_at']) : '') . '.'][$st];
    $ic = fn ($attrs, $icon, $title) => '<button type="button" class="cbg-ic" ' . $attrs . ' title="' . $e($title) . '" aria-label="' . $e($title) . '">' . tv_icon($icon, 'cbg-svg') . '</button>';
    $h .= '<div class="wqp" data-wqp-id="' . $id . '"><p class="cb-crumb">Work queue · #' . $id . '</p><h3 class="cb-title">' . $e($what) . '</h3>'
        . '<p class="wqp-st"><span class="wq-pill wq-p-' . $pill[1] . '">' . $pill[0] . '</span> <span>' . $line . '</span>'
        . (in_array($st, ['open', 'late'], true) ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="take">Take it</button>' : ($st === 'taken' ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="rel">Name its release</button>' : '')) . '</p>'
        . ($closed ? '<p data-tv-status="info" data-tv-label="Kept as it was:">A task that\'s done or withdrawn keeps its scope and steps as they were; its History has every change.</p>' : '')
        . tv_cb_wq_stages($pdo, $r, $closed);
    if (($r['ticket'] ?? '') === 'resolution') $h .= tv_cb_wq_brief($pdo, $r, $closed);
    // the scope (goal, in, out, done when): each a field with ✎
    $labels = ['goal' => ['Goal', 'What it achieves, in a sentence'], 'in_scope' => ['In scope', 'What this task covers'], 'out_scope' => ['Out of scope', 'What it leaves for another task'], 'done_when' => ['Done when', 'The check that says it\'s finished']];
    $h .= '<h4 class="wqp-h">Scope</h4><dl class="wqp-scope">';
    foreach ($labels as $k => [$lb, $hint]) {
        $v = trim((string) ($r[$k] ?? ''));
        $h .= '<div class="wqp-f" data-wqp-f="' . $k . '"><dt>' . $e($lb) . '</dt><dd>' . ($v !== '' ? '<span class="wqp-v">' . nl2br($e($v)) . '</span>' : '<span class="wqp-none">Not set yet · ' . $e($hint) . '</span>')
            . (!$closed ? $ic('data-wqp="edit" data-f="' . $k . '" data-v="' . $e($v) . '" data-l="' . $e($lb) . '"', 'pen', 'Edit ' . strtolower($lb) . ' of task #' . $id) : '') . '</dd></div>';
    }
    $p = (int) ($r['priority'] ?? 0);
    $h .= '</dl><h4 class="wqp-h">Priority</h4><div class="wqp-f wqp-pr"><span>' . ($p ? '<b>' . $e(GaugeTasks::PRIORITY[$p][0]) . '</b> · ' . $e(GaugeTasks::PRIORITY[$p][1]) : '<span class="wqp-none">Not set yet</span>') . '</span>'
        . (!$closed ? $ic('data-wqp="prio" data-v="' . ($p ?: '') . '"', 'pen', 'Edit the priority of task #' . $id) : '') . '</div>';
    // its due date (decisions/0181 §2's note of 2026-12-02: every open ticket a real due date), ✎ Edit with its History
    if (array_key_exists('due_on', $r)) { $dd = (string) ($r['due_on'] ?? '');
        $h .= '<h4 class="wqp-h">Due</h4><div class="wqp-f wqp-du"><span>' . ($dd !== '' ? '<b><time datetime="' . $e($dd) . '">' . $e(gmdate('M j, Y', (int) strtotime($dd . ' 00:00 UTC'))) . '</time></b>' . (!$closed && $dd < gmdate('Y-m-d') ? ' · passed: it\'s late' : '') : '<span class="wqp-none">Not set yet · late a day after it\'s added, while nobody has it</span>') . '</span>'
            . (!$closed ? $ic('data-wqp="due" data-v="' . $e($dd) . '"', 'pen', 'Edit the due date of task #' . $id) : '') . '</div>'; }
    // the decisions it rests on (Jason, 2026-11-24: "need task to show what ADR is attached to it or have the ability to look and
    // assign adrs"): each its number and title, opening on System Configuration → Decisions beside the board (Peek); Attach a
    // decision searches that page's own list; ✎ detaches, with History
    $ad = GaugeTasks::adrs($pdo, $id); $all = $ad ? GaugeTasks::decisions() : [];
    $h .= '<h4 class="wqp-h">Decisions <small>' . ($ad ? count($ad) . ' attached' : 'none attached yet') . '</small>' . ($ad && !$closed ? $ic('data-wqp="adredit"', 'pen', 'Edit the decisions attached to task #' . $id) : '') . '</h4><ul class="wqp-adrs">';
    foreach ($ad as $a) { $d = $all[$a['adr']] ?? null;
        if ($a['adr'] === 'none') { $h .= '<li data-adr="none"><a>No decision applies</a> <small>said by ' . $e((string) $a['who']) . '</small></li>'; continue; }   // the Planning gate's other answer (Piece 2)
        $h .= '<li data-adr="' . $e($a['adr']) . '"><a href="/admin/config/decisions?d=' . $e($a['adr']) . '" data-peek-frame title="' . $e('Open decision ' . $a['adr'] . ' beside the board') . '"><b>' . $e($a['adr']) . '</b> · ' . $e($d['title'] ?? 'not in the decisions list') . '</a>'
            . (!empty($d['status']) ? ' <small>' . $e($d['status']) . '</small>' : '') . '</li>'; }
    $h .= '</ul>';
    if (!$closed && !$ad) $h .= '<button type="button" class="cbg-b cbg-o cbg-sm" data-wqp="noadr">No decision applies</button> ';
    if (!$closed) $h .= '<button type="button" class="cbg-b cbg-o cbg-sm" data-wqp="adradd">' . tv_icon('plus', 'cbg-svg') . ' Attach a decision</button>'
        . '<form class="wq-form wqp-af" data-wqp-aform hidden><button type="button" class="cb-spx wq-x" data-wqp="acancel" aria-label="Close">×</button>'
        . '<label>Find a decision (its number or words in its title)<input name="q" maxlength="80" autocomplete="off" spellcheck="false" placeholder="e.g. 0175 or lifecycle"></label><ul class="wqp-ares" aria-live="polite"></ul></form>';
    // its steps: each see → do → confirm (CLAUDE.md "Every action is a task"); a step's confirmation is a record, corrected by ✎
    $steps = GaugeTasks::steps($pdo, $id); $n = count($steps); $nd = count(array_filter($steps, fn ($s) => $s['done_at'] !== null));
    $h .= '<h4 class="wqp-h">Steps <small>' . ($n ? $nd . ' of ' . $n . ' confirmed' : 'none yet') . '</small></h4><ol class="wqp-steps">';
    foreach ($steps as $s) {
        $done = $s['done_at'] !== null;
        $h .= '<li class="wqp-step' . ($done ? ' wqp-done' : '') . '" data-sid="' . (int) $s['id'] . '" data-see="' . $e($s['see']) . '" data-do="' . $e($s['do_what']) . '" data-confirm="' . $e($s['confirm']) . '" data-done="' . ($done ? '1' : '') . '">'
            . '<div class="wqp-sh"><span class="wqp-n">' . (int) $s['pos'] . '</span><span class="wqp-do">' . $e($s['do_what']) . '</span>'
            . (!$closed ? $ic('data-wqp="sedit"', 'pen', 'Edit step ' . (int) $s['pos']) : '') . '</div>'
            // read in order: what to see, how it's confirmed, then the press (the Design reviewer, 2026-11-24)
            . '<p><b>See:</b> ' . ($s['see'] !== '' ? $e($s['see']) : '<span class="wqp-none">Not set yet</span>') . '</p>'
            . '<p><b>Confirm:</b> ' . ($s['confirm'] !== '' ? $e($s['confirm']) : '<span class="wqp-none">Not set yet</span>') . '</p>'
            . ($done ? '<p class="wqp-ok">Confirmed by ' . $e($s['done_by']) . ', ' . $when((string) $s['done_at'], (string) $s['tz']) . '.</p>'
                : (!$closed ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqp="confirm">Confirm it\'s done</button>' : '')) . '<div class="wqp-slot"></div></li>';
    }
    $h .= '</ol>';
    if (!$closed) $h .= '<button type="button" class="cbg-b cbg-o cbg-sm" data-wqp="sadd">' . tv_icon('plus', 'cbg-svg') . ' Add a step</button>'
        . '<form class="wq-form wqp-sform" data-wqp-sform hidden><button type="button" class="cb-spx wq-x" data-wqp="scancel" aria-label="Close">×</button>'
        . '<label>See (what shows it needs doing)<input name="see" maxlength="600" data-spell></label><label>Do<input name="do_what" maxlength="600" required data-spell></label>'
        . '<label>Confirm (how we know it\'s done)<input name="confirm" maxlength="600" data-spell></label>'
        . '<div class="cbg-acts"><button type="submit" class="cbg-b">Add the step</button><button type="button" class="cbg-b cbg-o" data-wqp="scancel">Cancel</button></div></form>';
    // its design review before Building (#189: the designer's mockup, the specialists' reviews, the PM's approval)
    if (is_file(__DIR__ . '/design-review.php')) { require_once __DIR__ . '/design-review.php'; $h .= tv_cb_wq_design($pdo, $r); }
    // its release's pages at 1280 and 390, before and after (queue move 25, part d)
    if (trim((string) ($r['rel'] ?? '')) !== '' && is_file(__DIR__ . '/ba-screens.php')) { require_once __DIR__ . '/ba-screens.php'; $h .= tv_ba_screens_for_zip($pdo, (string) $r['rel']); }
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    // the sessions on it (Jason, 2026-12-03: "Every session is documented back to its ticket"; questions go to the ticket)
    if (class_exists('QueueDispatch') || (is_file(__DIR__ . '/../lib/QueueDispatch.php') && (require_once __DIR__ . '/../lib/QueueDispatch.php'))) {
        $recs = QueueDispatch::records($pdo, $id);
        // the sessions' spend from their hand-offs (#200 r2; plan O3: each Builder records its context and cost when it hands off)
        $sp = method_exists('QueueDispatch', 'spend') ? QueueDispatch::spend($pdo, $id) : ['n' => 0];
        $h .= '<h4 class="wqp-h">Sessions on it <small>' . ((string) ($r['session'] ?? '') !== '' ? 'worked by ' . $e((string) $r['session']) . ' · ' : '') . 'owned by ' . $e((string) ($r['owner'] ?: 'nobody yet'))
            . ($sp['n'] ? ' · spend $' . number_format((float) $sp['usd'], 2) . ' over ' . $sp['n'] . ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' : '') . '</small></h4>';
        $h .= $recs ? '<ul class="wqp-runs">' . implode('', array_map(fn ($x) => '<li class="wqp-run"><p><b>' . $e((string) $x['session']) . '</b> ' . $e(QueueDispatch::RECORD_KINDS[(string) $x['kind']] ?? (string) $x['kind'])
            . ((string) $x['kind'] === 'question' ? ($x['answered_at'] === null ? ' <span class="wq-hb wq-hb-h">Open question</span>' : ' <span class="wqp-tag">Answered</span>') : '')
            . ((string) $x['kind'] === 'incident' ? ' <span class="wq-hb wq-hb-h"' . (trim((string) ($x['rule'] ?? '')) !== '' ? ' title="' . $e((string) $x['rule']) . '"' : '') . '>' . $e((QueueDispatch::RULE_WORDS[(string) ($x['rule'] ?? '')] ?? 'Rule') . ' broken') . '</span>' : '')
            . ((string) $x['kind'] === 'end' && (isset($x['cost_usd']) || isset($x['context_k'])) ? ' <span class="wqp-tag">' . $e(trim((isset($x['context_k']) ? (int) $x['context_k'] . 'k context' : '') . (isset($x['context_k'], $x['cost_usd']) ? ', ' : '') . (isset($x['cost_usd']) ? '$' . number_format((float) $x['cost_usd'], 2) : ''))) . '</span>' : '') . ' · <time datetime="' . $e(gmdate('c', (int) strtotime($x['at'] . ' UTC'))) . '" data-tv-time>' . $e(gmdate('M j, H:i', (int) strtotime($x['at'] . ' UTC'))) . ' UTC</time></p><p>' . nl2br($e((string) $x['body'])) . '</p></li>', $recs)) . '</ul>'
            : '<p class="ak-note">No session has recorded work on it yet. A session records its start, decisions, questions, releases and outcome here (queue.py record).</p>';
    }
    $h .= '<div class="wqp-foot">' . $ic('data-wqp="hist"', 'clock', 'History of task #' . $id) . '<span>History: every change, with who and when</span></div><div class="wqp-hslot"></div>';
    return $h . '</div></div></div>';
}

/**
 * The Work queue as a table (Jason, 2026-12-03, the overhaul's §2; Work ticket #186), built to its approved mockup
 * (design/work-queue-table, revision 2: the design gate's passes, queue moves 96–99, and Release & QA's map, move 93).
 * One search and one Filters over four folds (Needs Founder and Active now open; Ready to run and Backlog and stale
 * closed), then the week's closed ones. Each row: status, ID, title (with its sub-line, and the session working it),
 * stage, the assigned role's pill (with "· PM": the Project Manager is on every ticket), area, its age, the next action
 * and ⋯. The rows, the filters' counts and paging come from the server (the config/wq tool, tv_cb_wq_list); the page
 * draws them (admin-control.js), as cards on a phone.
 */
/** Who writes a Founder ruling's brief (V12 role 28; 0180's appendix): a Resolution at Brief shows with it (#201). */
const TV_WQ_BRIEF_ROLE = 'Executive Translator & Briefing Lead';
const TV_WQ_SECTIONS = [
    // key => [name, what it holds, open by default, its age column]
    'needs' => ['Needs Founder', 'Tier 5: rulings only you can make', true, 'Waiting for'],
    'active' => ['Active now', 'a session is working on it', true, 'Working for'],
    'ready' => ['Ready to run', 'Building and held by a role; Request session asks the session manager to start one', false, 'Ready for'],
    'backlog' => ['Backlog and stale', 'Planning with no session. Stale: no activity for 7+ days and past due, or a duplicate', false, 'Quiet for'],
    'done' => ['Done and withdrawn this week', 'closed in the last 7 days, by its own check or withdrawn with a reason', false, 'Closed'],
];

/**
 * The roster of record, V12 (Jason's Tier 5 ruling of 2026-12-02: 36 roles, eight middle managers, no IT Manager; 0180's note
 * of 2026-12-03 (1); research/ai-results/w6-wave1/tv12-roster-map.md): name => layer. Until ticket #177 writes V12 into the
 * Team (TeamRoster), the Team's own active names are read beside it and any V12 doesn't name is left out.
 */
const TV_WQ_V12 = ['Founder' => 1, 'CEO' => 2, 'COO' => 2, 'CFO' => 2, 'CTO' => 2, 'CIO' => 2, 'CMO' => 2,
    'Project Manager' => 3, 'Customer Service Manager' => 3, 'Accounting Manager' => 3, 'Release & QA Engineering Lead' => 3, 'Data & Trust Governance Lead' => 3,
    'Editorial Director' => 3, 'Marketing Director' => 3, 'Sales Director' => 3,
    'Intake, Backlog & Prioritization Lead' => 4, 'Cognitive Load & Simplicity Guardian' => 4, 'Operations & Policy Director' => 4, 'Order & Fulfillment Lead' => 4,
    'Customer Support Specialists' => 4, 'Finance, Tax & Billing Ops' => 4, 'System Architect' => 4, 'Build & QA Sessions' => 4, 'Staging & Release Workers' => 4,
    'Operations & Reconciliation Manager' => 4, 'Schema & Migration Guards' => 4, 'Privacy & Decision 0066 Guards' => 4, 'Data & Ingestion Quality Specialist' => 4,
    'Trust, Safety & Dispute Specialist' => 4, 'Front-End Content Writers' => 4, 'Public UI/UX Designers' => 4, 'Executive Translator & Briefing Lead' => 4,
    'Brand & Campaign Strategists' => 4, 'SEO, Taxonomy & Funnel Analysts' => 4, 'Merchant Onboarding Specialists' => 4, 'Partnerships & Retention Leads' => 4];
/** The Team's older names for the same V12 roles (a stored owner or lane shows its V12 name). */
const TV_WQ_ALIAS = ['Chief Executive Officer' => 'CEO', 'Chief Operating Officer' => 'COO', 'Chief Financial Officer' => 'CFO', 'Chief Technology Officer' => 'CTO',
    'Chief Information Officer' => 'CIO', 'Chief Marketing Officer' => 'CMO', 'Founder / Chair' => 'Founder', 'Founder/Chair' => 'Founder', 'IT Manager' => 'Release & QA Engineering Lead',
    'Ops & Reconciliation Manager' => 'Operations & Reconciliation Manager', 'UI/UX Designers' => 'Public UI/UX Designers'];
/**
 * Area → who should have it (Release & QA's map, queue move 93, from the V12 map; the FRD's §2): the area's Tier 3 manager
 * first, the Project Manager second, then its two Tier 4 reports; never the Customer Service Manager by default. key =>
 * [the Area column's word, what it's about (words), its roles]. Engineering is the default; the first that matches wins.
 */
const TV_WQ_AREAS = [
    'crawler' => ['Crawler', '~\b(crawl\w*|common crawl|ingest\w*|indexer|research queue|datasets?)\b~i', ['Data & Trust Governance Lead', 'Project Manager', 'Data & Ingestion Quality Specialist', 'Schema & Migration Guards']],
    'money' => ['Money', '~\b(money|bookkeep\w*|ledger|quickbooks|billing|invoices?|refunds?|payouts?|payments?|pric(e|es|ing)|purchases?|tax|accounting)\b|\$\d|/admin/backoffice/money~i', ['Accounting Manager', 'Project Manager', 'Finance, Tax & Billing Ops', 'CFO']],
    'privacy' => ['Privacy', '~\b(privacy|private data|personal data|0066|nations?|tribal|sacred)\b~i', ['Data & Trust Governance Lead', 'Project Manager', 'Privacy & Decision 0066 Guards', 'Trust, Safety & Dispute Specialist']],
    'launch' => ['Launch', '~\b(launch gates?|go or no-go|launch checklist|jan(uary)? 1)\b~i', ['Project Manager', 'Intake, Backlog & Prioritization Lead', 'Operations & Policy Director', 'COO']],
    'search' => ['Search', '~\b(seo|search console|sitemaps?|search lock|rankings?|campaigns?|marketing)\b~i', ['Marketing Director', 'Project Manager', 'SEO, Taxonomy & Funnel Analysts', 'Brand & Campaign Strategists']],
    'sales' => ['Sales', '~\b(storefronts?|merchants?|sales|partners?(hips?)?|trvgo|listing plans?)\b~i', ['Sales Director', 'Project Manager', 'Merchant Onboarding Specialists', 'Partnerships & Retention Leads']],
    'support' => ['Support', '~\b(orders?|customers?|fulfil\w*|shipping|support requests?)\b~i', ['Customer Service Manager', 'Project Manager', 'Customer Support Specialists', 'Order & Fulfillment Lead']],
    'guides' => ['Guides', '~\b(guides?|articles?|wording|copy ?writ\w*|editorial|faq)\b~i', ['Editorial Director', 'Project Manager', 'Front-End Content Writers', 'Public UI/UX Designers']],
    'queue' => ['Queue', '~\b(work queue|tickets?|dispatch\w*|backlog|roster|intake)\b~i', ['Project Manager', 'Intake, Backlog & Prioritization Lead', 'Operations & Policy Director', 'COO']],
    'engineering' => ['Engineering', '', ['Release & QA Engineering Lead', 'Project Manager', 'Build & QA Sessions', 'Staging & Release Workers']],
];
/** The lanes the Team routes by (TeamRoster::LANES) → their area. */
const TV_WQ_LANE_AREA = ['accounting-manager' => 'money', 'customer-service-manager' => 'support', 'sales-director' => 'sales', 'marketing-director' => 'search', 'editorial-director' => 'guides', 'it-manager' => 'engineering', 'project-manager' => ''];

/** A role's one V12 name ('' when it isn't a role: a session or a person). */
function tv_cb_wq_v12(string $name): string
{
    $n = trim(preg_replace('/^system · /', '', $name)); $n = TV_WQ_ALIAS[$n] ?? $n;
    return isset(TV_WQ_V12[$n]) ? $n : '';
}

/** Where a ticket belongs: [area key, the Area column's word, its suggested roles (4, best first)]. */
function tv_cb_wq_route(array $t): array
{
    $lane = (string) ($t['lane'] ?? '');   // a lane set on it (queue.py lane), never one guessed from its path
    if (($k = TV_WQ_LANE_AREA[$lane] ?? '') !== '' && $lane !== 'it-manager') return [$k, TV_WQ_AREAS[$k][0], TV_WQ_AREAS[$k][2]];
    if ((string) ($t['flag'] ?? '') === 'money') return ['money', 'Money', TV_WQ_AREAS['money'][2]];
    $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? '')]);
    foreach (TV_WQ_AREAS as $k => [$word, $re, $roles]) if ($re !== '' && preg_match($re, $text)) return [$k, $word, $roles];
    $roles = TV_WQ_AREAS['engineering'][2];
    if (preg_match('/\b(page|layout|button|table|css|390|phone|mockup|design)\b/i', $text)) $roles = ['Release & QA Engineering Lead', 'Project Manager', 'Public UI/UX Designers', 'Build & QA Sessions'];
    return ['engineering', 'Engineering', $roles];
}

/**
 * Every role the Assign menu can show (Show all N roles), in V12's order, each [name, why it can't be chosen here or '']:
 * an executive is the CEO's to assign (0180 §5) and the Founder is reached only through a Tier 5 brief (R20).
 */
function tv_cb_wq_roles(PDO $pdo): array
{
    $have = [];
    try { require_once __DIR__ . '/../lib/TeamRoster.php'; foreach (TeamRoster::all($pdo) as $r) if ((string) ($r['status'] ?? '') === 'active' && ($v = tv_cb_wq_v12((string) $r['name'])) !== '') $have[$v] = true; } catch (Throwable $x) {}
    $out = [];
    foreach (TV_WQ_V12 as $n => $layer) $out[] = [$n, $n === 'Founder' ? 'Only a Tier 5 ruling goes to the Founder, through the CEO (R20)' : ($layer === 2 ? 'Only the CEO assigns an executive (0180 §5)' : '')];
    return $out;
}

/** Two letters for a role's mark (Release & QA Engineering Lead → RQ; CFO → CF). */
function tv_cb_wq_ini(string $n): string
{
    $w = array_values(array_filter(preg_split('/[\s,&\/]+/', $n), fn ($x) => $x !== '' && !in_array(strtolower($x), ['and', 'of', 'the'], true)));
    if (count($w) === 1) return strtoupper(substr($w[0], 0, 2));
    return strtoupper(substr($w[0], 0, 1) . substr($w[1], 0, 1));
}

/** Launch or After launch (Jason's Tier 5 ruling, 2026-12-03, 0181's note): provisional until the Launch Checklist exists. */
function tv_cb_wq_launch(array $t, string $parentWhat = ''): string
{
    $text = (string) $t['what'] . ' ' . (string) $t['why'] . ' ' . $parentWhat;
    if (preg_match('/\blaunch (gate|checklist)\b|\bgate [1-6]\b|^Launch gate/i', $text)) return 'Launch: a Launch Checklist item (provisional)';
    if ((string) ($t['flag'] ?? '') === 'money' || preg_match('/\b(money|refunds?|payments?|charges?|billing)\b/i', $text)) return 'Launch: protects money (provisional)';
    if (preg_match('/\b(live harm|broken|down|outage|fails? on live|data loss|security|leak)\b/i', $text)) return 'Launch: a live harm (provisional)';
    return 'After launch (provisional)';
}

/** An age in a few characters: 14 min, 1 h 05, 3 d. */
function tv_cb_wq_ago(int $s): string
{
    $s = max(0, $s);
    if ($s < 3600) return max(1, intdiv($s, 60)) . ' min';
    if ($s < 86400) { $h = intdiv($s, 3600); $m = intdiv($s % 3600, 60); return $h . ' h' . ($h < 10 && $m ? ' ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : ''); }
    return intdiv($s, 86400) . ' d';
}

/** One ticket as a row, and the section it sits in. */
function tv_cb_wq_trow(PDO $pdo, array $t, array $places, array $openQ, array $parents): array
{
    $id = (int) $t['id']; $st = (string) $t['state']; $closed = in_array($st, ['done', 'withdrawn'], true);
    $tk = (string) ($t['ticket'] ?? 'work') ?: 'work'; $sg = (string) ($t['stage'] ?? '');
    $owner = (string) $t['owner_now']; $sess = (string) ($t['session'] ?? ''); $rel = (string) $t['rel_now'];
    $ready = class_exists('QueueDispatch') && QueueDispatch::ready($t); $hold = trim((string) ($t['hold'] ?? ''));
    $now = time(); $ts = fn ($d) => $d ? (int) strtotime($d . ' UTC') : 0;
    $last = max($ts($t['at']), $ts($t['owner_at'] ?? null), $ts($t['stage_at'] ?? null), $ts($t['session_at'] ?? null), $ts($t['cleared_at'] ?? null), $ts($t['undone_at'] ?? null));
    $due = (string) ($t['due_on'] ?? ''); $quiet = $now - $last > 7 * 86400; $dupOf = (int) ($t['_dup'] ?? 0);
    $stale = !$closed && ($dupOf > 0 || ($quiet && $due !== '' && $due < gmdate('Y-m-d')));   // Jason's R2 addition: 7+ days quiet and past due, or a duplicate
    // Needs Founder holds only a Resolution waiting for his answer, which the brief's gate lets through only complete (#201;
    // 0180 §1 Tier 5, 0179 rule 3, R20). A brief still being written is with its writer, in Backlog; a parked ticket too.
    $tier5 = !$closed && $tk === 'resolution' && $sg === 'waiting';
    $parked = !$closed && $sg === GaugeTasks::HOLD; $draft = !$closed && !$parked && $tk === 'resolution' && $sg === 'brief';
    $byPerson = $owner !== '' && !str_starts_with($owner, 'system · ') && tv_cb_wq_v12($owner) === '';
    $sec = $closed ? 'done' : ($tier5 ? 'needs' : ($parked ? 'backlog' : ($sess !== '' || $st === 'fixing' || $byPerson ? 'active' : ($ready ? 'ready' : 'backlog'))));
    [$area, $areaWord, $sug] = tv_cb_wq_route($t);
    // the pill: the role that has it (an assigned role, else the area's own), "· PM" beside it: the PM is on every ticket
    $ownRole = tv_cb_wq_v12($owner);
    $role = $tier5 ? 'Founder' : ($ownRole !== '' && $ownRole !== 'Project Manager' ? $ownRole : ($draft ? TV_WQ_BRIEF_ROLE : (tv_cb_wq_v12((string) ($t['_laneName'] ?? '')) ?: $sug[0])));
    // the session working it, as a link to it (R26: never a dead end), or the person who has it
    $who = null;
    if ($sess !== '' || ($owner !== '' && $ownRole === '')) {
        $s = $sess !== '' ? $sess : $owner;
        $sid = preg_match('/session_[A-Za-z0-9]+/', $s, $m) ? $m[0] : '';
        $who = ['who' => trim(preg_replace('/\s*\(?session_[A-Za-z0-9]+\)?/', '', $s)) ?: 'A session', 'id' => $sid, 'href' => $sid !== '' ? 'https://claude.ai/code/' . $sid : ''];
    }
    // its status: a mark, a colour and a word (never colour alone); a hold in amber with its exact reason
    $status = $closed ? ['tone' => 'ok', 'word' => $st === 'done' ? 'Done' : 'Withdrawn']
        : ($tier5 ? ['tone' => 'call', 'word' => 'Your ruling']
        : ($parked ? ['tone' => 'held', 'word' => 'On hold']
        : ($sec === 'active' ? ['tone' => 'run', 'word' => 'Working']
        : ($draft ? ['tone' => 'held', 'word' => 'Brief']
        : ($ready ? ['tone' => 'ok', 'word' => 'Ready']
        : ($stale ? ['tone' => 'held', 'word' => 'Stale']
        : ($hold !== '' ? ['tone' => 'held', 'word' => 'Held']
        : ($st === 'late' ? ['tone' => 'held', 'word' => 'Late'] : ['tone' => 'info', 'word' => 'Open']))))))));
    $gate = !$closed ? (array) ($t['_gate'] ?? []) : [];
    $sub = $closed ? (string) $t['done_how']
        : ($tier5 ? 'Its brief is complete: answer A, B or in your words'
        : ($parked ? 'On hold: ' . (GaugeTasks::holdWhy($pdo, $id) ?: 'no reason recorded')
        : ($draft ? ($gate ? 'Brief: still missing ' . implode(', ', $gate) . ' · the ' . TV_WQ_BRIEF_ROLE . ' writes it' : 'Brief complete: ready to send to the Founder')
        : ($stale ? ($dupOf ? 'A duplicate of #' . $dupOf : 'Quiet 7+ days and past its due date (' . $due . ')')
        : ($hold !== '' ? $hold : ($rel !== '' ? 'In ' . $rel : ''))))));
    if ($sec === 'backlog' && !$parked && !$draft) $sub = trim($sub . ($sub !== '' ? ' · ' : '') . tv_cb_wq_launch($t, (string) ($parents[(int) ($t['parent_id'] ?? 0)] ?? '')));
    if (!$closed && ($openQ[$id] ?? 0)) $sub = trim($sub . ' · ' . $openQ[$id] . ' open question' . ($openQ[$id] === 1 ? '' : 's'), ' ·');
    // one button: the next step, its verb what happens now (R23)
    $next = $closed ? ['label' => 'History', 'act' => 'hist']
        : ($tier5 ? ['label' => 'Decide', 'act' => 'page']
        : ($sec === 'active' || $parked || $draft ? ['label' => 'Open', 'act' => 'page']
        : ($ready ? ['label' => 'Request session', 'act' => 'request']
        : ($hold !== '' || $stale ? ['label' => 'Open', 'act' => 'page']
        : ($owner === '' ? ['label' => 'Take it', 'act' => 'take'] : ['label' => 'Assign', 'act' => 'assign'])))));
    $sgName = (method_exists('GaugeTasks', 'stageName') ? GaugeTasks::stageName($tk, $sg) : '') ?: ($closed ? ($st === 'done' ? 'Done' : 'Withdrawn') : 'Planning');
    $design = '';
    try { if (!$closed && $sg === 'planning' && is_file(__DIR__ . '/../lib/DesignGate.php')) { require_once __DIR__ . '/../lib/DesignGate.php'; if (class_exists('DesignGate') && method_exists('DesignGate', 'due') && DesignGate::due($pdo, $t)) $design = ' · design'; } } catch (Throwable $x) {}
    $at = $sec === 'active' ? max($ts($t['session_at'] ?? null), $ts($t['owner_at'] ?? null)) : ($sec === 'done' ? max($ts($t['cleared_at'] ?? null), $ts($t['undone_at'] ?? null)) : ($sec === 'backlog' ? $last : max($ts($t['stage_at'] ?? null), $ts($t['at']))));
    $at = $at ?: $ts($t['at']);
    $off = $closed ? array_fill_keys(['assign', 'take', 'move', 'rel', 'handoff', 'withdraw', 'request'], 'It\'s closed')
        : ($tier5 ? array_fill_keys(['assign', 'take', 'move', 'rel', 'handoff', 'withdraw', 'request'], 'A Founder ruling: Decide opens its brief')   // one button: Decide (R23; #201)
        : ['request' => $ready ? '' : 'Only a Ready to run ticket: the Project Manager\'s scope gate passes it first']);
    $row = ['id' => $id, 'ref' => '#' . $id, 'title' => (string) ($t['what'] !== '' ? $t['what'] : $t['item']), 'sub' => $sub, 'sess' => $who,
        'stage' => ($tk !== 'work' ? GaugeTasks::TICKETS[$tk][0] . ' · ' : '') . $sgName . $design,
        'role' => ['name' => $role, 'ini' => tv_cb_wq_ini($role), 'pm' => $role !== 'Project Manager'],
        'area' => $areaWord, 'areaKey' => $area, 'status' => $status,
        'at' => gmdate('c', $at), 'age' => tv_cb_wq_ago($now - $at), 'last' => $last ? gmdate('c', $last) : '',
        'next' => $next, 'launch' => tv_cb_wq_launch($t, (string) ($parents[(int) ($t['parent_id'] ?? 0)] ?? '')), 'owner' => $owner,
        '_sug' => $sug, '_state' => $st, '_tk' => $tk, '_stage' => $sg, '_stale' => $stale, '_hold' => $hold !== '', '_off' => array_filter($off)];
    return [$sec, $row];
}

/** The queue's rows by section (each in its order: stale last, then late, oldest activity first within a state). */
function tv_cb_wq_sections(PDO $pdo): array
{
    $q = ControlGauges::queueGauge($pdo); $tasks = $q['tasks']; $places = tv_cb_wq_places($pdo, $tasks);
    if (is_file(__DIR__ . '/../lib/QueueDispatch.php')) require_once __DIR__ . '/../lib/QueueDispatch.php';
    $openQ = class_exists('QueueDispatch') ? QueueDispatch::openQuestions($pdo) : [];
    $laneNames = [];
    try { require_once __DIR__ . '/../lib/TeamRoster.php'; foreach (TeamRoster::LANES as $l) $laneNames[$l] = TeamRoster::laneName($pdo, $l); } catch (Throwable $x) {}
    $parents = []; try { foreach ($pdo->query("SELECT id, what FROM control_gauge_tasks WHERE gauge = 'area:goals'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $parents[(int) $k] = (string) $v; } catch (Throwable $x) {}
    $seen = [];   // a duplicate: the same title open twice; the later one is stale, pointing at the first
    foreach ($tasks as $t) if (!in_array($t['state'], ['done', 'withdrawn'], true)) { $k = mb_strtolower(trim((string) $t['what'])); if (!isset($seen[$k])) $seen[$k] = (int) $t['id']; }
    $out = array_fill_keys(array_keys(TV_WQ_SECTIONS), []);
    foreach ($tasks as $t) {
        $closed = in_array($t['state'], ['done', 'withdrawn'], true);
        $t['_gate'] = $closed ? [] : GaugeTasks::gate($pdo, $t);
        try { $t['_lane'] = class_exists('TeamRoster') ? TeamRoster::lane($pdo, $t) : ''; } catch (Throwable $x) { $t['_lane'] = ''; }
        $t['_laneName'] = (string) ($t['lane'] ?? '') !== '' ? ($laneNames[(string) $t['lane']] ?? '') : '';   // a lane set on it (queue.py lane), not one guessed from its path
        $k = mb_strtolower(trim((string) $t['what'])); $t['_dup'] = !$closed && isset($seen[$k]) && $seen[$k] !== (int) $t['id'] ? $seen[$k] : 0;
        [$sec, $row] = tv_cb_wq_trow($pdo, $t, $places, $openQ, $parents);
        $out[$sec][] = $row;
    }
    $rank = fn ($r) => [$r['_stale'] ? 1 : 0, ['late' => 0, 'waiting' => 0, 'open' => 1, 'taken' => 2, 'fixing' => 3][$r['_state']] ?? 4, strtotime($r['at'])];
    foreach ($out as $s => &$rows) usort($rows, fn ($a, $b) => $s === 'done' ? strtotime($b['at']) <=> strtotime($a['at']) : $rank($a) <=> $rank($b)); unset($rows);
    return $out;
}

/** The Filters: group => [its name, [value => [label, test]]]. Several groups at once; one value per group. */
function tv_cb_wq_filters(): array
{
    $areas = []; foreach (TV_WQ_AREAS as $k => [$w]) $areas[$k] = [$w, fn ($r) => $r['areaKey'] === $k];
    return [
        'area' => ['Area', $areas],
        'status' => ['Status', ['held' => ['Held', fn ($r) => $r['_hold']], 'late' => ['Late', fn ($r) => $r['_state'] === 'late'], 'stale' => ['Stale', fn ($r) => $r['_stale']]]],
        'launch' => ['Launch', ['launch' => ['Launch', fn ($r) => str_starts_with($r['launch'], 'Launch')], 'after' => ['After launch', fn ($r) => str_starts_with($r['launch'], 'After')]]],
        'type' => ['Type', ['work' => ['Work', fn ($r) => $r['_tk'] === 'work'], 'audit' => ['Audit', fn ($r) => $r['_tk'] === 'audit'], 'resolution' => ['Resolution', fn ($r) => $r['_tk'] === 'resolution']]],
    ];
}

/**
 * config/wq's list (tools.php): one section's rows after the search (#id, title, role, area) and the Filters. sec=counts:
 * each section's count after them, how many match of how many in all, and each filter's count (for its menu).
 */
function tv_cb_wq_list(PDO $pdo, array $in): array
{
    $all = tv_cb_wq_sections($pdo); $F = tv_cb_wq_filters();
    $raw = trim((string) ($in['q'] ?? '')); $s = mb_strtolower(ltrim($raw, '#')); $byId = preg_match('/^#?\d+$/', $raw) === 1;   // "#12" or "12": that ticket
    $hit = function (array $r, string $skip = '') use ($s, $F, $in, $byId) {
        if ($byId && (string) $r['id'] !== $s) return false;
        if (!$byId && $s !== '' && !str_contains(mb_strtolower($r['title'] . ' ' . $r['role']['name'] . ' ' . $r['area'] . ' ' . $r['sub'] . ' ' . (string) ($r['sess']['who'] ?? '')), $s)) return false;
        foreach ($F as $g => [, $opts]) if ($g !== $skip && ($v = (string) ($in[$g] ?? '')) !== '' && isset($opts[$v]) && !($opts[$v][1])($r)) return false;
        return true;
    };
    $sec = (string) ($in['sec'] ?? 'backlog');
    if ($sec === 'counts') {
        $c = []; $m = 0; $n = 0; $open = [];
        foreach ($all as $k => $rows) { $c[$k] = 0; foreach ($rows as $r) { if ($k !== 'done') { $n++; $open[] = $r; } if ($hit($r)) { $c[$k]++; if ($k !== 'done') $m++; } } }
        $c['_match'] = $m; $c['_total'] = $n;
        foreach ($F as $g => [, $opts]) foreach ($opts as $v => [, $f]) $c[$g . ':' . $v] = count(array_filter($open, fn ($r) => $hit($r, $g) && $f($r)));
        return [[], 0, $c];
    }
    $rows = array_values(array_filter($all[$sec] ?? [], $hit));
    // Needs Founder, one at a time (#201): the oldest waiting ruling only; the fold's count still says how many wait
    if ($sec === 'needs' && $rows) { $n = count($rows); $rows = [$rows[0]]; if ($n > 1) $rows[0]['sub'] = '1 of ' . $n . ' waiting: the next shows once you decide · ' . $rows[0]['sub']; }
    return [$rows, count($rows), []];
}

/** Request session (Ready to run): the session manager is asked now, through build-requests.json (QueueDispatch::request). */
function tv_cb_wq_request(PDO $pdo, int $id, string $who): string
{
    require_once __DIR__ . '/../lib/QueueDispatch.php';
    return QueueDispatch::request($pdo, $id, $who);
}

/** Undo an assign (its toast's Undo): back to the owner it had, while nobody has moved it since. */
function tv_cb_wq_unassign(PDO $pdo, int $id, string $was, string $now, string $who): string
{
    $t = GaugeTasks::task($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
    if ((string) $t['owner'] !== $now) throw new RuntimeException('Task #' . $id . ' has moved on since (it\'s with ' . ((string) $t['owner'] ?: 'nobody') . '): assign it again from its row.');
    if ($was !== '') return GaugeTasks::assign($pdo, $id, $was, $who) . ' (undone)';
    $pdo->prepare("UPDATE control_gauge_tasks SET owner = '', owner_at = NULL WHERE id = ? AND owner = ?")->execute([$id, $now]);
    ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' given back by ' . $now . ' (Undo of its assign): nobody has it', $who);
    return 'Undone: nobody has #' . $id . ' again.';
}

/** The queue's top and its folds: one search (/), one Filters with its tags and the count, the sections, the Assign menu. */
function tv_cb_wq_tables(PDO $pdo, string $newBtn): array
{
    $e = 'tv_w_e';
    try { $cnt = tv_cb_wq_list($pdo, ['sec' => 'counts'])[2]; } catch (Throwable $x) { $cnt = []; }
    $fl = []; foreach (tv_cb_wq_filters() as $g => [$name, $opts]) { $o = []; foreach ($opts as $v => [$label]) $o[] = [$v, $label]; $fl[] = [$g, $name, $o]; }
    $areas = []; foreach (TV_WQ_AREAS as $k => [$w, , $roles]) $areas[$k] = [$w, $roles];
    $h = '<div class="wq-tb"><label class="wq-srch"><span class="wq-si" aria-hidden="true">⌕</span><input type="search" data-wq-q placeholder="Search tickets: id, title, role, area" aria-label="Search tickets: id, title, role, area" spellcheck="false"><kbd title="Press / to search">/</kbd></label>'
        . '<span class="wq-fw"><button type="button" class="wq-fb" data-wq-flt aria-haspopup="true" aria-expanded="false">' . tv_icon('filter', 'cbg-svg') . ' Filters <b data-wq-fcount hidden>0</b> ▾</button>'
        . '<div class="wq-fl" data-wq-flist hidden role="dialog" aria-label="Filters"></div></span>' . $newBtn . '</div>'
        . '<div class="wq-tags"><span data-wq-tags></span><span class="wq-cnt" data-wq-cnt>' . (int) ($cnt['_match'] ?? 0) . ' of ' . (int) ($cnt['_total'] ?? 0) . ' tickets</span></div>';
    $top = $h;
    $h = '<div class="wq-secs" data-wq-filters="' . $e(json_encode($fl, JSON_UNESCAPED_UNICODE)) . '" data-wq-roles="' . $e(json_encode(tv_cb_wq_roles($pdo), JSON_UNESCAPED_UNICODE)) . '" data-wq-areas="' . $e(json_encode($areas, JSON_UNESCAPED_UNICODE)) . '"'
        . ' data-wq-lanes="' . $e(json_encode(array_map(fn ($l) => [$l[0], $l[0] === 'it-manager' ? 'Release & QA Engineering Lead' : $l[1]], (array) ($GLOBALS['tv_wq_lanes'] ?? [])), JSON_UNESCAPED_UNICODE)) . '">';
    foreach (TV_WQ_SECTIONS as $k => [$name, $say, $open, $ageCol]) {
        $h .= '<details class="wq-sec" data-wq-sec="' . $e($k) . '" data-wq-age="' . $e($ageCol) . '"' . ($open ? ' open' : '') . '><summary><span class="wq-tw" aria-hidden="true">▸</span><b>' . $e($name) . '</b> <span class="wq-sn" data-wq-sn="' . $e($k) . '">' . (int) ($cnt[$k] ?? 0) . '</span><small>' . $e($say) . '</small></summary>'
            . '<div class="wq-rows" data-wq-rows aria-busy="true"><div class="wq-sk" aria-label="Loading ' . $e(strtolower($name)) . '"><i></i><i></i><i></i></div></div></details>';
    }
    return [$top, $h . '</div>'
        // the Assign menu (one): the area's suggested roles first (the current one marked), a role the viewer can't assign greyed
        // with its reason, then Search roles and Show all N roles; ×, Esc and a click outside close it; a sheet from the bottom on a phone
        . '<div class="wq-am" role="dialog" aria-label="Assign" hidden><h4><span data-wq-amt>Assign</span><button type="button" class="wq-amx" aria-label="Close (Esc)" title="Close (Esc)">×</button></h4>'
        . '<p class="wq-amh">Suggested for <b data-wq-ama></b></p><div class="wq-ams" data-wq-amsug></div>'
        . '<input type="search" data-wq-amq placeholder="Search roles" aria-label="Search roles" spellcheck="false"><div class="wq-ams" data-wq-amall hidden></div>'
        . '<button type="button" class="wq-amall" data-wq-amshow>Show all ' . count(TV_WQ_V12) . ' roles ▸</button>'
        . '<div class="wq-amo"><button type="button" data-wq-amme>Take it myself</button><button type="button" data-wq-amsess>A session…</button></div></div>'
        . '<div class="wq-toast" aria-live="polite"><span data-wq-ta></span></div>'];
}

function tv_cb_workqueue(PDO $pdo): string
{
    $e = 'tv_w_e';
    try { $q = ControlGauges::queueGauge($pdo); } catch (Throwable $x) {
        return '<section class="ak-card tv-bleed cb-box" id="cb-wq"><h3 class="cb-title">Work queue</h3><p data-tv-status="bad" data-tv-label="Couldn\'t read the queue:">' . $e($x->getMessage()) . ' Reload the page to try again.</p></section>'; }
    $c = $q['counts']; $tasks = $q['tasks']; $places = tv_cb_wq_places($pdo, $tasks);
    if (is_file(__DIR__ . '/../lib/QueueDispatch.php')) require_once __DIR__ . '/../lib/QueueDispatch.php';   // Ready to Run and holds (Jason, 2026-12-03 §1)
    $order = ['waiting' => -1, 'late' => 0, 'open' => 1, 'taken' => 2, 'fixing' => 3, 'done' => 4, 'withdrawn' => 5];   // a Founder ruling waiting first (Piece 2)
    foreach ($tasks as &$tk) $tk['_gate'] = in_array($tk['state'], ['done', 'withdrawn'], true) ? [] : GaugeTasks::gate($pdo, $tk); unset($tk);
    // its lane (decisions/0180 R2: the owning middle manager, by who does the work; TeamRoster::lane) and who may hand it off
    try { require_once __DIR__ . '/../lib/TeamRoster.php'; foreach ($tasks as &$tk) $tk['_lane'] = TeamRoster::lane($pdo, $tk); unset($tk);
        $GLOBALS['tv_wq_lanes'] = array_map(fn ($l) => [$l, TeamRoster::laneName($pdo, $l)], TeamRoster::LANES);
        $GLOBALS['tv_wq_founder'] = class_exists('Access') && Access::isFounder(); } catch (Throwable $x) {}
    // what the Team's agents found and suggested (Jason, 2026-11-25: "The que should reflect the work that agents have found and suggested")
    $GLOBALS['tv_wq_team'] = []; $sug = [];
    if (is_file(__DIR__ . '/../lib/TeamRunner.php')) { require_once __DIR__ . '/../lib/TeamRunner.php';
        try { $cl = TeamRunner::ceiling($pdo); $sug = TeamRunner::openSuggestions($pdo);
            foreach (TeamRunner::STEPS as $k => [$slug, , $act, $def]) { if ($k === 'audit' || !TeamRunner::built($k)) continue; $d = TeamRoster::doer($pdo, $slug, $act, $def); if (!$d) continue; $ro = $d[0];   // a role on standby: the next active role above it (decisions/0180 §5)
                $GLOBALS['tv_wq_team'][(string) $ro['slug']] = [(string) $ro['name'], TeamRunner::STEP_AT[$k][$cl] === 'off' ? 'Waits for agents to work past ' . TeamRunner::CEILINGS[$cl][0] : '']; }
        } catch (Throwable $x) {} }
    $types = []; foreach ($tasks as $x) $types[(int) $x['id']] = (string) ($x['ticket'] ?? '');
    foreach ($tasks as &$tk) $tk['_agent'] = ['found' => ($tk['ticket'] ?? '') === 'audit' || ($types[(int) ($tk['parent_id'] ?? 0)] ?? '') === 'audit', 'sug' => $sug[(int) $tk['id']] ?? 0, 'flag' => (string) ($tk['flag'] ?? '') !== '']; unset($tk);
    // late and open by priority first (1, 2, 3, then not set), as they were added within each (Jason, 2026-11-24: "set priorities")
    $pk = fn ($t) => in_array($t['state'], ['late', 'open'], true) ? ((int) ($t['priority'] ?? 0) ?: 4) : 0;
    usort($tasks, fn ($a, $b) => [$order[$a['state']], $pk($a), (int) $a['id']] <=> [$order[$b['state']], $pk($b), (int) $b['id']]);
    // each task's steps, counted for its row
    try { $sc = []; foreach ($pdo->query('SELECT task_id, COUNT(*) n, SUM(done_at IS NOT NULL) d FROM control_gauge_task_steps GROUP BY task_id')->fetchAll(PDO::FETCH_ASSOC) as $x) $sc[(int) $x['task_id']] = [(int) $x['n'], (int) $x['d']];
        foreach ($tasks as &$tk) { $tk['n_steps'] = $sc[(int) $tk['id']][0] ?? 0; $tk['n_done'] = $sc[(int) $tk['id']][1] ?? 0; } unset($tk); } catch (Throwable $x) {}
    // and the decisions attached to each, by number, for its row
    try { $ad = []; foreach ($pdo->query('SELECT task_id, adr FROM control_gauge_task_adrs WHERE removed_at IS NULL ORDER BY adr')->fetchAll(PDO::FETCH_ASSOC) as $x) $ad[(int) $x['task_id']][] = $x['adr'];
        foreach ($tasks as &$tk) $tk['adrs'] = $ad[(int) $tk['id']] ?? []; unset($tk); } catch (Throwable $x) {}
    $active = array_filter($tasks, fn ($t) => !in_array($t['state'], ['done', 'withdrawn'], true));
    $closed = array_filter($tasks, fn ($t) => in_array($t['state'], ['done', 'withdrawn'], true));
    $stage = $q['k']; $score = (float) $q['score'];
    $label = 'Work queue: ' . number_format($score, 0) . ' percent, ' . TV_SG_STAGES[$stage][0];
    $sum = ($c['waiting'] ?? 0 ? $c['waiting'] . ' waiting for you · ' : '') . $c['late'] . ' late · ' . $c['open'] . ' open · ' . $c['taken'] . ' taken · ' . $c['fixing'] . ' being fixed · ' . $c['done'] . ' done this week';
    $target = $q['target_approved']
        ? '<p class="wq-tg">Target: <b>' . $e((string) $q['target']) . '</b> (approved by ' . $e((string) $q['target_approved']['who']) . ').</p>'
        : '<div class="cbg-acts wq-tg"><span>Target: not set · proposed: <b>' . $e(ControlGauges::QUEUE['target_proposed']) . '</b></span>'
          . '<button type="button" class="cbg-b cbg-sm cbg-o" data-cbg="target" data-g="rt:' . $e(ControlGauges::QUEUE['id']) . '" data-value="' . $e(ControlGauges::QUEUE['target_proposed']) . '" data-title="Work queue">Approve the target</button></div>';
    // the filter: one dropdown button (CLAUDE.md "Filters on a list or queue are one dropdown button like Shortcuts")
    $f = [['all', 'Everything open', count($active)], ['waiting', 'Waiting for you', $c['waiting'] ?? 0], ['late', 'Late', $c['late']], ['open', 'Open', $c['open']], ['taken', 'Taken', $c['taken']], ['fixing', 'Being fixed', $c['fixing']]];
    // and by type and stage (Piece 2, handoffs/piece2-team.md §4.1): the same one button, each with its count
    foreach (GaugeTasks::TICKETS as $k => [$nm]) $f[] = ['tk:' . $k, $nm . ' tickets', count(array_filter($active, fn ($t) => ((string) ($t['ticket'] ?? 'work') ?: 'work') === $k))];
    foreach (GaugeTasks::STAGES['work'] as $k => [$nm]) $f[] = ['stage:' . $k, 'Work at ' . $nm, count(array_filter($active, fn ($t) => (string) ($t['stage'] ?? '') === $k))];
    foreach ((array) ($GLOBALS['tv_wq_lanes'] ?? []) as [$lk, $ln]) $f[] = ['lane:' . $lk, 'Lane: ' . $ln, count(array_filter($active, fn ($t) => ($t['_lane'] ?? '') === $lk))];   // R2
    $f[] = ['agent:found', 'Found by agents', count(array_filter($active, fn ($t) => !empty($t['_agent']['found'])))];
    $f[] = ['agent:suggest', 'Has suggestions', count(array_filter($active, fn ($t) => !empty($t['_agent']['sug'])))];
    $f[] = ['agent:flag', 'Words suggest a high-risk territory', count(array_filter($active, fn ($t) => !empty($t['_agent']['flag'])))];
    $fmenu = implode('', array_map(fn ($x) => '<button type="button" role="menuitemradio" aria-checked="' . ($x[0] === 'all' ? 'true' : 'false') . '" data-wq-f="' . $x[0] . '">' . $e($x[1]) . ' <span>' . (int) $x[2] . '</span></button>', $f));
    // Add a task: where (a gauge or an area), what, why, source (Jason's four fields, 2026-11-24)
    $opts = ''; $grp = '';
    foreach ($places as $k => [$gname, $title]) { if ($gname !== $grp) { $opts .= ($grp !== '' ? '</optgroup>' : '') . '<optgroup label="' . $e($gname) . '">'; $grp = $gname; } $opts .= '<option value="' . $e($k) . '">' . $e($title) . '</option>'; }
    $opts .= ($grp !== '' ? '</optgroup>' : '') . '<option value="area:new">A new area…</option>';
    // Create new ticket, a conversation (the A-fix; decisions/0180's note of 2026-12-02 ~22:20 UTC: #385's form was rejected as
    // clerk-style): a Title, a Type (the four request models, each said in plain words) and the first words to the Project
    // Manager, with files and screenshots through the one uploader. No gauge list: the PM infers where it goes. It answers in
    // the conversation below; nothing is queued or claimed until the Founder approves.
    if (is_file(__DIR__ . '/../lib/TicketIntake.php')) require_once __DIR__ . '/../lib/TicketIntake.php';
    $intake = '';
    if (class_exists('TicketIntake')) {
        $types = implode('', array_map(fn ($k, $v) => '<label><input type="radio" name="intent" value="' . $e($k) . '" required> <b>' . $e($v[0]) . '</b> <small>' . $e(ucfirst($v[1])) . '</small></label>', array_keys(TicketIntake::INTENTS), TicketIntake::INTENTS));
        $intake = '<form class="wq-form wqi-form" data-wqi-form hidden><button type="button" class="cb-spx wq-x" data-wqi="cancel" aria-label="Close">×</button>'
            . '<label>Title<input type="text" name="title" maxlength="400" required data-spell placeholder="a few words for what it is"></label>'
            . '<fieldset class="wqp-ch wq-intent"><legend>Type</legend>' . $types . '</fieldset>'
            . '<label>Tell the Project Manager<textarea name="words" rows="4" maxlength="20000" required data-spell placeholder="what you see or want, and why: the PM asks for anything it needs"></textarea></label>'
            . '<label class="wqi-up">Files or screenshots (optional)<input type="file" name="files" accept=".md,.txt,.pdf,.docx,.png,.jpg,.jpeg,.webp,.gif" multiple></label>'
            . '<div class="cbg-acts"><button type="submit" class="cbg-b">Start the conversation</button><button type="button" class="cbg-b cbg-o" data-wqi="cancel">Cancel</button></div>'
            . '<p class="wq-meta">Nothing is queued yet. The Project Manager answers here with what it understood: the tier, where it goes, the plan and any conflicts. It goes in the queue only when the Founder approves it.</p></form>'
            . '<div class="wqi-box" data-wq-draft hidden></div>' . tv_cb_wq_drafts($pdo);
    }
    // a row's ✎ Edit reuses this form's select (where, what, why, source: Jason's four fields of 2026-11-24); sessions add tasks through git (queue.py)
    $form = '<form class="wq-form" data-wq-form hidden><button type="button" class="cb-spx wq-x" data-wq="cancel" aria-label="Close">×</button>'
        . '<label>Gauge or area<select name="gauge" required><option value="">Choose…</option>' . $opts . '</select></label>'
        . '<label class="wq-newarea" hidden>The new area\'s name<input name="area" maxlength="60" data-spell placeholder="e.g. Marketplace"></label>'
        . '<label>Type<select name="ticket">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e($k) . '"' . ($k === 'work' ? ' selected' : '') . '>' . $e($v[0] . ': ' . lcfirst($v[1])) . '</option>', array_keys(GaugeTasks::TICKETS), GaugeTasks::TICKETS)) . '</select></label>'
        . '<label>What needs to be done<input name="what" maxlength="400" required data-spell></label>'
        . '<label>Why (what it fixes, or who asked)<textarea name="why" rows="2" maxlength="400" required data-spell></textarea></label>'
        . '<label>Source<input name="source" maxlength="255" spellcheck="false" placeholder="a decision, a hand-off, or whose words and when"></label>'
        . '<div class="cbg-acts"><button type="submit" class="cbg-b">Add the task</button><button type="button" class="cbg-b cbg-o" data-wq="cancel">Cancel</button></div></form>';
    // the table (Jason, 2026-12-03 §2; #186, design/work-queue-table revision 2): one search and one Filters over the folds,
    // each fold's rows from the server (config/wq, tv_cb_wq_list), drawn by the page (admin-control.js), cards on a phone
    $newBtn = ($intake !== '' ? '<button type="button" class="wq-new" data-wqi="new">' . tv_icon('plus', 'cbg-svg') . ' New ticket</button>' : '<button type="button" class="wq-new" data-wq="add">' . tv_icon('plus', 'cbg-svg') . ' Add a task</button>')
        . '<a class="cbg-ic wq-team" href="/admin/config/team" data-peek-frame title="Open the Team: the roles that work this queue" aria-label="Open the Team: the roles that work this queue">' . tv_icon('users', 'cbg-svg') . '</a>';
    [$tbar, $list] = tv_cb_wq_tables($pdo, $newBtn);
    $done = '';
    static $css = false; $style = $css ? '' : '<style>#cb .cb-wq .wq-top{display:flex;gap:.9rem;align-items:center;flex-wrap:wrap;margin:.3rem 0 .6rem}#cb .wq-read{flex:1 1 16rem;min-width:0}#cb .wq-read p{margin:.2rem 0;font-size:13.5px}#cb .wq-why2{color:var(--tv-meta,#6b5d49)}#cb .wq-tg{display:flex;flex-wrap:wrap;gap:.4rem .6rem;align-items:center;font-size:13.5px}#cb .wq-bar{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between;margin:.4rem 0}#cb .wq-bar .cbg-b[hidden]{display:none}#cb .wq-fm{position:relative}#cb .wq-fm .akt-rml{right:0;left:auto;min-width:13rem;max-width:calc(100vw - 6px)}#cb .wq-fm .akt-rml button{white-space:normal}#cb .wq-fm .akt-rml button span{flex-shrink:0}#cb .wq-fm .akt-rml button,#cb .wq-it .akt-rml button{display:flex;justify-content:space-between;gap:.6rem;width:100%;border:0;background:none;text-align:left;padding:.42rem .55rem;border-radius:.4rem;font:500 .9rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wq-fm .akt-rml button[aria-checked=true]{font-weight:700;background:var(--tv-card-b,#EFE7D3)}#cb .wq-it .akt-rml button:disabled{opacity:.55;cursor:not-allowed;flex-direction:column}#cb .wq-it .akt-rml small{font-size:11.5px;color:var(--tv-meta,#6b5d49)}#cb .wq-form{position:relative;display:grid;gap:.45rem;background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.5rem;padding:.7rem 2.2rem .7rem .7rem;margin:.4rem 0}#cb .wq-form[hidden],#cb .wq-form label[hidden]{display:none}#cb .wq-form label{display:grid;gap:.2rem;font-size:13px;font-weight:600}#cb .wq-form input,#cb .wq-form select,#cb .wq-form textarea{font:400 14px var(--tv-font-ui,inherit);padding:.4rem .5rem;border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.4rem;background:#FFFBF2;color:var(--tv-ink,#2A1D14);max-width:100%;min-width:0}#cb .wq-x{position:absolute;top:.3rem;right:.4rem}#cb .wq-list{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:minmax(0,1fr);gap:3px}#cb .wq-it{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-left:4px solid var(--tv-taupe,#7A6A52);border-radius:.5rem;padding:.45rem .6rem}#cb .wq-it[hidden],#cb .wq-main:not(.wq-showall) > [data-wq-more],#cb .wq-grp[hidden],#cb .wq-all[hidden]{display:none}#cb .wq-all{margin-top:.4rem}#cb .wq-go{border:0;background:none;padding:0;text-align:left;font:600 14px var(--tv-font-ui,inherit);color:var(--tv-link,#92400E);text-decoration:underline;cursor:pointer}#cb .wq-pri{font:700 11.5px var(--tv-font-ui,inherit);border-radius:999px;padding:.05rem .45rem;background:var(--tv-btn,#92400E);color:var(--tv-btn-text,#E4DCC5)}#cb .wq-goal{color:var(--tv-ink,#2A1D14)}#cb .wqp-st{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;font-size:13.5px}#cb .wqp-h{margin:.9rem 0 .35rem;font:700 14px var(--tv-font-ui,inherit)}#cb .wqp-h small{font-weight:400;color:var(--tv-meta,#6b5d49)}#cb .wqp-scope{margin:0;display:grid;gap:.4rem}#cb .wqp-f{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.5rem;padding:.45rem .6rem}#cb .wqp-f dt{font:600 12.5px var(--tv-font-ui,inherit);color:var(--tv-meta,#6b5d49)}#cb .wqp-f dd{margin:.15rem 0 0;display:flex;gap:.5rem;align-items:flex-start;justify-content:space-between;font-size:13.5px}#cb .wqp-v{overflow-wrap:anywhere}#cb .wqp-none{color:var(--tv-meta,#6b5d49);font-style:italic}#cb .wqp-pr{display:flex;gap:.5rem;align-items:center;justify-content:space-between;font-size:13.5px}#cb .wqp-steps{margin:0;padding:0;list-style:none;display:grid;gap:3px}#cb .wqp-step{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-left:4px solid var(--tv-taupe,#7A6A52);border-radius:.5rem;padding:.45rem .6rem;font-size:13px}#cb .wqp-step.wqp-done{border-left-color:#3f6b55}#cb .wqp-step p{margin:.15rem 0}#cb .wqp-sh{display:flex;gap:.45rem;align-items:center;flex-wrap:wrap}#cb .wqp-n{font-weight:700;min-width:1.2rem}#cb .wqp-do{flex:1 1 12rem;font-weight:600}#cb .wqp-ok{color:#3f6b55}#cb .wqp-foot{display:flex;gap:.5rem;align-items:center;margin-top:.9rem;font-size:12.5px;color:var(--tv-meta,#6b5d49)}#cb .wqp-body .cbg-b[data-wqp=sadd]{margin-top:.4rem}#cb .wqp-ef{margin-top:.35rem}#cb .wqp-h .cbg-ic{margin-left:.4rem;vertical-align:middle}#cb .wqp-adrs{list-style:none;margin:0 0 .4rem;padding:0;display:grid;gap:3px}#cb .wqp-adrs li{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.5rem;padding:.4rem .6rem;font-size:13.5px}#cb .wqp-adrs a{color:var(--tv-link,#92400E)}#cb .wqp-adrs small{color:var(--tv-meta,#6b5d49)}#cb .wqp-ares{list-style:none;margin:0;padding:0;display:grid;gap:2px;max-height:16rem;overflow:auto}#cb .wqp-ares button{width:100%;text-align:left;border:1px solid var(--tv-card-edge,#E3DBC6);background:#FFFBF2;border-radius:.4rem;padding:.35rem .5rem;font:13px var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wqp-ares button:disabled{opacity:.6;cursor:default}#cb .wqp-ch{border:0;margin:0;padding:0;display:grid;gap:.3rem}#cb .wqp-ch legend{font:600 13px var(--tv-font-ui,inherit);margin-bottom:.2rem}#cb .wqp-ch label{display:flex;gap:.4rem;align-items:baseline;font-weight:400;flex-wrap:wrap}#cb .wqp-ch small{color:var(--tv-meta,#6b5d49)}#cb .wqp-ck{display:flex!important;gap:.4rem;align-items:center;font-weight:400!important}#cb .wqp-ef textarea{width:100%}#cb .wq-grp{border:1px solid var(--tv-card-edge,#E3DBC6);border-left:4px solid #8a5a00;border-radius:.5rem;background:#FFFBF2}#cb .wq-grp summary{cursor:pointer;padding:.5rem .6rem;font-size:14px}#cb .wq-gn{font-weight:700}#cb .wq-grp summary{list-style:none;display:flex;flex-wrap:wrap;gap:.25rem;align-items:baseline}#cb .wq-grp summary::-webkit-details-marker{display:none}#cb .wq-gc{display:inline-block;width:1rem;color:var(--tv-meta,#6b5d49);transform:rotate(-90deg);transition:transform 150ms ease-out}#cb .wq-grp details[open] .wq-gc{transform:none}#cb .wq-gl{margin:0 .6rem .4rem;font-size:13px;color:var(--tv-meta,#6b5d49)}#cb .wq-in{padding:0 .3rem .3rem}#cb .wq-it.wq-new{box-shadow:0 0 0 2px var(--tv-btn,#92400E)}#cb details.wq-ws{margin:.1rem 0 0}#cb details.wq-ws summary{cursor:pointer;font-size:12.5px;color:var(--tv-link,#92400E)}#cb .wq-late{border-left-color:var(--cb-hold)}#cb .wq-fixing{border-left-color:var(--tv-river,#3B5A6B)}#cb .wq-done{border-left-color:#3f6b55}#cb .wq-withdrawn{opacity:.8}#cb .wq-it.cbg-flash{box-shadow:0 0 0 2px var(--tv-btn,#92400E)}#cb .wq-h{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}#cb .wq-nm{flex:1 1 12rem;min-width:0;font-weight:600;font-size:14px}#cb .wq-acts{display:flex;gap:.3rem;align-items:center;margin-left:auto}#cb .wq-pill{border-radius:999px;padding:.05rem .5rem;font:600 11.5px var(--tv-font-ui,inherit);border:1px solid currentColor;white-space:nowrap}#cb .wq-p-late{color:var(--cb-hold)}#cb .wq-p-n{color:var(--tv-taupe,#7A6A52)}#cb .wq-p-a{color:#8a5a00}#cb .wq-p-r{color:var(--tv-river,#3B5A6B)}#cb .wq-p-g{color:#3f6b55}#cb .wq-p-w{color:var(--tv-meta,#6b5d49)}#cb .wq-it p{margin:.15rem 0;font-size:13px}#cb .wq-meta{color:var(--tv-meta,#6b5d49);font-size:12.5px}#cb .wq-why,#cb .wq-src{color:var(--tv-ink,#2A1D14)}#cb .wq-src{overflow-wrap:anywhere}#cb .wq-hist{border-top:1px dashed var(--tv-card-edge,#E3DBC6);margin-top:.35rem;padding-top:.3rem;font-size:12.5px}#cb .wq-hist ol{margin:0;padding-left:1.1rem}#cb .wq-hist span{color:var(--tv-meta,#6b5d49)}#cb .wq-hh{font-weight:700}#cb details.wq-closed{margin-top:.6rem}#cb details.wq-closed summary{cursor:pointer;font-size:13.5px}#cb .wq-tk{font:600 11.5px var(--tv-font-ui,inherit);border-radius:999px;padding:.05rem .5rem;background:var(--tv-tag,#EDE6D5);border:1px solid var(--tv-card-edge,#E3DBC6);color:var(--tv-ink,#2A1D14)}#cb .wq-lane{font:500 11.5px var(--tv-font-ui,inherit);border-radius:999px;padding:.05rem .5rem;border:1px solid var(--tv-card-edge,#E3DBC6);color:var(--tv-meta,#6B5A4A)}#cb .wq-stg{font-size:12.5px;color:var(--tv-meta,#6b5d49)}#cb .wq-bar2{display:flex;gap:.4rem;align-items:center}#cb .wq-waiting{border-left-color:var(--cb-hold)}#cb .wqp-strip{display:flex;margin:.5rem 0 .3rem;padding:0;list-style:none}#cb .wqp-strip li{flex:1;text-align:center;font-size:12px;padding:.3rem .2rem;border:1px solid var(--tv-line-strong,#CBB98D);background:var(--tv-card-a,#F6F1E4);min-width:0;overflow-wrap:anywhere}#cb .wqp-strip li:first-child{border-radius:999px 0 0 999px}#cb .wqp-strip li:last-child{border-radius:0 999px 999px 0}#cb .wqp-strip li+li{border-left:0}#cb .wqp-strip .wqp-sd{background:color-mix(in srgb,var(--tv-sage,#92BEA5) 35%,var(--tv-card-a,#F6F1E4))}#cb .wqp-strip .wqp-sn{background:var(--tv-umber,#3E2B1F);color:var(--tv-on-umber,#EFE3C8);font-weight:600}#cb .wqp-gate{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin:.3rem 0}#cb .wqp-gate p{flex:1 1 100%;margin:0}.wqp-flag{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin:.3rem 0}.wqp-flag p{flex:1 1 100%;margin:0}#cb .wqp-opt{display:grid;grid-template-columns:1fr 1fr;gap:.5rem}#cb .wqp-opt>div{border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.5rem;padding:.5rem .6rem;background:var(--tv-card-a,#F6F1E4)}#cb .wqp-opt .wqp-rec{border:2px solid var(--tv-btn,#92400E)}#cb .wqp-opt dl{margin:.2rem 0 0}#cb .wqp-ans{display:flex;flex-wrap:wrap;gap:.4rem;margin:.5rem 0}#cb .wq-ag{color:var(--tv-hold,#8f5600);font-size:12.5px;font-weight:600}#cb .wq-hb{border-radius:999px;padding:.05rem .5rem;font:600 11.5px var(--tv-font-ui,inherit);white-space:nowrap;border:1px solid currentColor}#cb .wq-hb-h{color:var(--tv-hold,#8f5600);background:color-mix(in srgb,var(--tv-hold,#8f5600) 10%,transparent)}#cb .wq-hb-r{color:var(--tv-umber,#3E2B1F);background:color-mix(in srgb,var(--tv-sage,#92BEA5) 40%,transparent);border-color:var(--tv-sage,#92BEA5)}#cb .wq-hold{color:var(--tv-hold,#8f5600);font-size:12.5px;overflow-wrap:anywhere}#cb .wq-batch{margin:.3rem 0 .5rem}#cb .wq-bl{margin:.3rem 0;padding-left:1.2rem;font-size:13px}#cb .wq-bl li{margin:.25rem 0}#cb .wq-bl small{color:var(--tv-meta,#6b5d49)}.wq-blive{display:inline-block;margin-left:.3rem;padding:0 .45rem;border-radius:999px;font-size:12px;font-weight:600;background:color-mix(in srgb,var(--tv-sage,#8FBCA8) 35%,transparent);color:var(--tv-ink,#2A1D14)}#cb .wq-batch .cbg-acts{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}#cb .wq-batch small{font-size:12.5px}#cb .wqp-runs{list-style:none;margin:0;padding:0;display:grid;gap:3px}#cb .wqp-run{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.5rem;padding:.45rem .6rem;font-size:13px}#cb .wqp-run p{margin:.15rem 0}#cb .wqp-rh{display:flex;gap:.5rem;align-items:flex-start;justify-content:space-between}#cb .wqp-tag{font:600 11.5px var(--tv-font-ui,inherit);border-radius:999px;padding:.05rem .45rem;background:var(--tv-tag,#EDE6D5);border:1px solid var(--tv-card-edge,#E3DBC6)}#cb .wq-intent label{display:block;font-weight:400}#cb .wq-intent small{display:block;margin-left:1.5rem;color:var(--tv-meta,#6b5d49)}#cb .wqi-box{position:relative;background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-card-edge,#E3DBC6);border-left:4px solid var(--tv-btn,#92400E);border-radius:.5rem;padding:.7rem 2.2rem .7rem .7rem;margin:.4rem 0}#cb .wqi-box[hidden]{display:none}#cb .wqi-box h4{margin:0 0 .3rem;font:700 14.5px var(--tv-font-ui,inherit)}#cb .wqi-box h5{margin:.7rem 0 .3rem;font:700 13.5px var(--tv-font-ui,inherit)}#cb .wqi-box p{margin:.2rem 0;font-size:13.5px}#cb .wqi-cf,#cb .wqi-refs,#cb .wqi-dl{list-style:none;margin:0;padding:0;display:grid;gap:3px}#cb .wqi-cf li,#cb .wqi-refs li,#cb .wqi-dl li{background:#FFFBF2;border:1px solid var(--tv-card-edge,#E3DBC6);border-radius:.4rem;padding:.35rem .5rem;font-size:13px;display:flex;gap:.45rem;align-items:center;flex-wrap:wrap;overflow-wrap:anywhere;min-width:0}#cb .wqi-cf li span,#cb .wqi-refs li span,#cb .wqi-dl li span{flex:1 1 12rem;min-width:0}#cb .wqi-k{font:600 11.5px var(--tv-font-ui,inherit);border-radius:999px;padding:.05rem .45rem;border:1px solid currentColor;white-space:nowrap}#cb .wqi-k-rule,#cb .wqi-k-claim,#cb .wqi-k-adr{color:var(--cb-hold,#8f5600)}#cb .wqi-k-set{color:var(--tv-river,#3B5A6B)}#cb .wqi-plan{display:grid;gap:.45rem}#cb .wqi-plan label{display:grid;gap:.2rem;font-size:13px;font-weight:600}#cb .wqi-plan textarea,#cb .wqi-plan input,#cb .wqi-plan select{font:400 14px var(--tv-font-ui,inherit);padding:.4rem .5rem;border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.4rem;background:#FFFBF2;color:var(--tv-ink,#2A1D14);max-width:100%;min-width:0;box-sizing:border-box;width:100%}#cb .wqi-acts{display:flex;flex-wrap:wrap;gap:.45rem;align-items:center;margin-top:.6rem}#cb .wqi-up{display:grid;gap:.2rem;font-size:13px;font-weight:600;margin-top:.35rem}#cb .wqi-up input{max-width:100%;font-size:13px}#cb details.wqi-drafts{margin:.3rem 0 .5rem}#cb details.wqi-drafts summary{cursor:pointer;font-size:13.5px}#cb .wqi-form{display:grid;gap:.5rem}#cb .wqi-form[hidden]{display:none}#cb .wqi-form label,#cb .wqi-say label{display:grid;gap:.2rem;font-size:13px;font-weight:600}#cb .wqi-form input[type=text],#cb .wqi-form textarea,#cb .wqi-say textarea{font:400 14px var(--tv-font-ui,inherit);padding:.45rem .55rem;border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.4rem;background:#FFFBF2;color:var(--tv-ink,#2A1D14);width:100%;max-width:100%;min-width:0;box-sizing:border-box}#cb .wqi-th{list-style:none;margin:.3rem 0;padding:0;display:grid;gap:.4rem}#cb .wqi-m{border-radius:.5rem;padding:.45rem .6rem;font-size:13.5px;max-width:92%;min-width:0;overflow-wrap:anywhere;border:1px solid var(--tv-card-edge,#E3DBC6)}#cb .wqi-m p{margin:.15rem 0;white-space:pre-line}#cb .wqi-m small{display:block;color:var(--tv-meta,#6b5d49);font-size:12px}#cb .wqi-m-person{justify-self:end;background:#FFFBF2}#cb .wqi-m-pm{justify-self:start;background:#EEF3F5;border-color:#C9D6DC}#cb .wqi-m-file{justify-self:end;background:transparent;border-style:dashed;font-size:12.5px}#cb .wqi-say{display:grid;gap:.4rem;margin:.4rem 0}#cb .wqi-say .wqi-acts{margin-top:0}#cb .wqi-u{display:grid;gap:.15rem;margin:.3rem 0;padding:0}#cb .wqi-u div{display:flex;gap:.4rem;flex-wrap:wrap;font-size:13.5px}#cb .wqi-u dt{font-weight:700;min-width:6.5rem}#cb .wqi-u dd{margin:0;flex:1 1 12rem;min-width:0;white-space:pre-line;overflow-wrap:anywhere}#cb .wqi-cf li .wqi-k{flex:0 0 auto}#cb .wqi-adj summary{cursor:pointer;font-weight:600;font-size:13.5px;margin:.4rem 0}#cb .wqi-up input,#cb .wqi-form input[type=file]{max-width:100%;font-size:13px}@media (max-width:767px){#cb .wq-acts{margin-left:0;flex-basis:100%;justify-content:flex-start}#cb .wq-fm .akt-rml{right:auto;left:0}#cb .wqp-opt{grid-template-columns:1fr}#cb .wqp-strip li{font-size:11px}}#cb .cb-wq{position:relative}#cb .wq-fb,#cb .wq-new{white-space:nowrap;flex:0 0 auto}#cb .wq-fb .cbg-svg,#cb .wq-new .cbg-svg{width:16px;height:16px;flex:0 0 16px}#cb .wq-tb{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin:.5rem 0 .45rem}#cb .wq-srch{flex:1 1 18rem;min-width:0;display:flex;align-items:center;gap:.45rem;background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.2rem .6rem;color:var(--tv-meta,#6B5B45)}#cb .wq-srch input{flex:1;min-width:0;border:0;background:none;font:400 14px var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);padding:.3rem 0;outline:none}#cb .wq-srch:focus-within{border-color:var(--tv-btn,#92400E);box-shadow:0 0 0 2px color-mix(in srgb,var(--tv-btn,#92400E) 25%,transparent)}#cb .wq-srch kbd{font:600 .72rem var(--tv-font-ui,inherit);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.3rem;padding:0 .35rem}#cb .wq-fw{position:relative}#cb .wq-fb{display:inline-flex;align-items:center;gap:.35rem;background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;padding:.45rem .8rem;font:600 .88rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wq-fb b{background:var(--tv-sage,#92BEA5);color:var(--tv-umber,#3E2B1F);border-radius:999px;padding:0 .4rem;font-size:.75rem}#cb .wq-fb b[hidden]{display:none}#cb .wq-fl{position:absolute;right:0;top:calc(100% + 4px);z-index:30;width:min(20rem,calc(100vw - 6px));background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.8rem;box-shadow:0 14px 34px -14px rgba(42,29,20,.5);padding:.5rem;display:grid;gap:.35rem}#cb .wq-fl[hidden]{display:none}#cb .wq-fl fieldset{border:0;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.3rem}#cb .wq-fl legend{font:600 .72rem var(--tv-font-ui,inherit);color:var(--tv-meta,#6B5B45);text-transform:uppercase;letter-spacing:.05em;margin:.2rem 0}#cb .wq-fl button{border:1px solid var(--tv-line-strong,#CBB98D);background:#FFFBF2;border-radius:999px;padding:.15rem .6rem;font:500 .82rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wq-fl button[aria-pressed=true]{background:var(--tv-umber,#3E2B1F);color:#F6F1E4;border-color:var(--tv-umber,#3E2B1F)}#cb .wq-fl button i{font-style:normal;color:inherit;opacity:.75;margin-left:.25rem}#cb .wq-new{display:inline-flex;align-items:center;gap:.3rem;background:none;border:1px solid var(--tv-link,#92400E);color:var(--tv-link,#92400E);border-radius:.6rem;padding:.45rem .8rem;font:600 .88rem var(--tv-font-ui,inherit);cursor:pointer}#cb .wq-tags{display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;margin:0 0 .6rem}#cb .wq-tags [data-wq-tags]{display:contents}#cb .wq-tag{background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:999px;padding:.1rem .2rem .1rem .65rem;font-size:.8rem;display:inline-flex;align-items:center;max-width:100%}#cb .wq-tag button{border:0;background:none;width:24px;height:24px;border-radius:999px;color:var(--tv-meta,#6B5B45);cursor:pointer;font-size:1rem;line-height:1}#cb .wq-cnt{color:var(--tv-meta,#6B5B45);font-size:.82rem;margin-left:auto}#cb .wq-secs{display:grid;grid-template-columns:minmax(0,1fr);gap:.8rem}#cb details.wq-sec{background:var(--tv-sec,#EDE6D5);border:1px solid var(--tv-card-edge,#D9CDAF);border-radius:.9rem;overflow:hidden;min-width:0}#cb details.wq-sec>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.55rem;padding:.6rem .9rem;font:700 .95rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14)}#cb details.wq-sec>summary::-webkit-details-marker{display:none}#cb details.wq-sec>summary small{font:400 .8rem var(--tv-font-ui,inherit);color:var(--tv-meta,#6B5B45);margin-left:.2rem}#cb .wq-tw{width:18px;color:var(--tv-meta,#6B5B45);display:inline-block;transition:transform 150ms ease-out}#cb details.wq-sec[open] .wq-tw{transform:rotate(90deg)}#cb .wq-sn{font:600 .78rem var(--tv-font-ui,inherit);background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:999px;padding:0 .5rem;color:var(--tv-meta,#6B5B45)}#cb .wq-t{width:100%;border-collapse:collapse;background:var(--tv-card-a,#F6F1E4)}#cb .wq-t th{font:600 .74rem var(--tv-font-ui,inherit);color:var(--tv-meta,#6B5B45);text-align:left;padding:.45rem .6rem;background:var(--tv-sec,#EDE6D5);border-top:1px solid var(--tv-card-edge,#D9CDAF);border-bottom:1px solid var(--tv-card-edge,#D9CDAF);white-space:nowrap}#cb .wq-t .r{text-align:right}#cb .wq-t td{padding:.45rem .6rem;border-bottom:1px solid var(--tv-card-edge,#D9CDAF);vertical-align:middle;height:44px;font-size:13.5px}#cb .wq-t tr:hover td{background:#F1EAD8}#cb .wq-t.compact td{height:36px;padding-top:.25rem;padding-bottom:.25rem}#cb .wq-t tr.cbg-flash td{background:color-mix(in srgb,var(--tv-sage,#92BEA5) 30%,var(--tv-card-a,#F6F1E4))}#cb .wq-st{display:inline-flex;align-items:center;gap:.35rem;font:600 .78rem var(--tv-font-ui,inherit);white-space:nowrap}#cb .wq-st i{width:10px;height:10px;border-radius:999px;display:inline-block;background:var(--tv-taupe,#7A6A52)}#cb .wq-st.call{color:#8A3A0C}#cb .wq-st.call i{background:#C85A17}#cb .wq-st.run{color:#2F5A45}#cb .wq-st.run i{background:var(--tv-sage,#92BEA5);box-shadow:0 0 0 3px #92BEA544}#cb .wq-st.ok{color:#2F5A45}#cb .wq-st.ok i{background:#fff;border:2px solid #2F5A45;box-sizing:border-box}#cb .wq-st.held{color:var(--tv-hold,#8f5600)}#cb .wq-st.held i{background:var(--tv-hold,#8f5600)}#cb .wq-st.info{color:var(--tv-meta,#6B5B45)}#cb .wq-id{font:600 .8rem ui-monospace,Menlo,monospace;color:var(--tv-meta,#6B5B45);white-space:nowrap}#cb .wq-tt{border:0;background:none;padding:0;text-align:left;font:600 14px var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wq-tt:hover{text-decoration:underline}#cb .wq-sub{display:block;color:var(--tv-meta,#6B5B45);font-size:.78rem;margin-top:.1rem;overflow:hidden;text-overflow:ellipsis;max-width:18rem;white-space:nowrap}#cb .wq-ss{display:block;font:500 .74rem ui-monospace,Menlo,monospace;color:#2F5A45}#cb .wq-ss a{color:#2F5A45;font-weight:700}#cb .wq-stg{font-size:.82rem;white-space:nowrap}#cb .wq-pill{display:inline-flex;align-items:center;gap:.3rem;background:#fff;border:1px solid var(--tv-line-strong,#CBB98D);border-radius:999px;padding:.12rem .55rem .12rem .25rem;font:600 .78rem var(--tv-font-ui,inherit);white-space:nowrap;max-width:100%}#cb .wq-av{width:20px;height:20px;flex:0 0 20px;border-radius:999px;background:var(--tv-umber,#3E2B1F);color:#F6F1E4;font:700 .62rem var(--tv-font-ui,inherit);display:grid;place-items:center}#cb .wq-pm{color:var(--tv-meta,#6B5B45);font-weight:400}#cb .wq-ar{font-size:.82rem;color:var(--tv-meta,#6B5B45)}#cb .wq-age{font-size:.8rem;color:var(--tv-meta,#6B5B45);white-space:nowrap;border-bottom:1px dotted currentColor;cursor:help}#cb .wq-act{white-space:nowrap;text-align:right}#cb .wq-b1{background:none;border:1px solid var(--tv-link,#92400E);color:var(--tv-link,#92400E);border-radius:.5rem;padding:.3rem .65rem;font:600 .8rem var(--tv-font-ui,inherit);cursor:pointer}#cb .wq-b1.fill{background:var(--tv-btn,#92400E);color:var(--tv-btn-text,#F6F1E4);border-color:var(--tv-btn,#92400E)}#cb .wq-b1:disabled{opacity:.55;cursor:not-allowed}#cb .wq-ic{width:30px;height:30px;border-radius:999px;border:1px solid var(--tv-line-strong,#CBB98D);background:var(--tv-card-a,#F6F1E4);color:var(--tv-ink,#2A1D14);display:inline-grid;place-items:center;vertical-align:middle;margin-left:.3rem;font-weight:700;cursor:pointer}#cb .wq-mw{position:relative;display:inline-block}#cb .wq-mm{position:absolute;right:0;top:calc(100% + 4px);z-index:30;min-width:15rem;background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.6rem;box-shadow:0 14px 34px -14px rgba(42,29,20,.5);padding:.3rem;display:grid;text-align:left}#cb .wq-mm[hidden]{display:none}#cb .wq-mm.up{top:auto;bottom:calc(100% + 4px)}#cb .wq-mm button{border:0;background:none;text-align:left;padding:.42rem .55rem;border-radius:.4rem;font:500 .86rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer;white-space:normal}#cb .wq-mm button:hover{background:#EDE3CC}#cb .wq-mm button:disabled{opacity:.6;cursor:not-allowed}#cb .wq-mm small{display:block;color:var(--tv-meta,#6B5B45);font-size:.72rem}#cb .wq-empty{margin:0;padding:.8rem 1rem;background:var(--tv-card-a,#F6F1E4);border-top:1px solid var(--tv-card-edge,#D9CDAF);color:var(--tv-meta,#6B5B45);font-size:.9rem}#cb .wq-sk{background:var(--tv-card-a,#F6F1E4);padding:.6rem .8rem;display:grid;gap:.6rem}#cb .wq-sk i{display:block;height:14px;border-radius:.3rem;background:linear-gradient(90deg,#E9DFC8,#F3ECDC,#E9DFC8);background-size:200% 100%;animation:wqsk 1.2s linear infinite}@keyframes wqsk{to{background-position:-200% 0}}@media (prefers-reduced-motion:reduce){#cb .wq-sk i{animation:none}}#cb .wq-more{display:block;margin:0;width:100%;border:0;border-top:1px solid var(--tv-card-edge,#D9CDAF);background:var(--tv-sec,#EDE6D5);padding:.5rem;font:600 .84rem var(--tv-font-ui,inherit);color:var(--tv-link,#92400E);cursor:pointer}#cb .wq-am{position:absolute;z-index:40;width:19rem;max-width:calc(100vw - 6px);background:var(--tv-card-a,#F6F1E4);border:1px solid var(--tv-line-strong,#CBB98D);border-radius:.8rem;box-shadow:0 14px 34px -14px rgba(42,29,20,.5);padding:.5rem;box-sizing:border-box}#cb .wq-am[hidden]{display:none}#cb .wq-am h4{margin:.1rem .3rem .35rem;font:700 .82rem var(--tv-font-ui,inherit);display:flex;justify-content:space-between;align-items:center}#cb .wq-amx{border:0;background:none;font-size:1.1rem;color:var(--tv-meta,#6B5B45);cursor:pointer;width:30px;height:30px;border-radius:999px}#cb .wq-amh{font:600 .7rem var(--tv-font-ui,inherit);color:var(--tv-meta,#6B5B45);text-transform:uppercase;letter-spacing:.06em;margin:.35rem .35rem .15rem}#cb .wq-ams{display:grid;max-height:15rem;overflow:auto}#cb .wq-ams[hidden]{display:none}#cb .wq-ams button,#cb .wq-amo button{display:flex;align-items:center;gap:.5rem;width:100%;text-align:left;border:0;background:none;padding:.42rem .45rem;border-radius:.45rem;font:500 .86rem var(--tv-font-ui,inherit);color:var(--tv-ink,#2A1D14);cursor:pointer}#cb .wq-ams button:hover,#cb .wq-ams button:focus,#cb .wq-ams button.hi{background:#EDE3CC}#cb .wq-ams button small{margin-left:auto;color:var(--tv-meta,#6B5B45);font-size:.72rem}#cb .wq-ams button:disabled{opacity:.6;cursor:not-allowed}#cb .wq-ams .why{display:block;font-size:.72rem;color:var(--tv-meta,#6B5B45);margin:-.25rem .45rem .2rem 2.2rem}#cb .wq-am input{width:100%;box-sizing:border-box;border:1px solid var(--tv-line-strong,#CBB98D);background:#fff;border-radius:.45rem;padding:.4rem .55rem;font:400 14px var(--tv-font-ui,inherit);margin:.3rem 0}#cb .wq-amall{border:0;background:none;color:var(--tv-link,#92400E);font:600 .86rem var(--tv-font-ui,inherit);padding:.42rem .45rem;cursor:pointer}#cb .wq-amall[hidden]{display:none}#cb .wq-amo{display:flex;gap:.3rem;border-top:1px solid var(--tv-card-edge,#D9CDAF);margin-top:.3rem;padding-top:.3rem}#cb .wq-amo button{width:auto;color:var(--tv-link,#92400E);font-weight:600}.wq-toast{position:fixed;right:1rem;bottom:1rem;z-index:60;max-width:26rem;display:grid;gap:.4rem}.wq-toast:empty{display:none}.wq-toast .tv-note{margin:0;box-shadow:0 10px 26px -10px rgba(0,0,0,.5)}.wq-toast .wq-tu{margin-left:.5rem;background:none;border:1px solid currentColor;border-radius:.45rem;padding:.2rem .55rem;font:600 .82rem var(--tv-font-ui,inherit);color:var(--tv-link,#92400E);cursor:pointer}@media (max-width:767px){#cb .wq-srch kbd{display:none}#cb .wq-srch{flex-basis:100%}#cb .wq-tags{gap:.3rem}#cb details.wq-sec{border-radius:.5rem}#cb details.wq-sec>summary small{display:none}#cb .wq-t thead{display:none}#cb .wq-t,#cb .wq-t tbody{display:block}#cb .wq-t tr{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.15rem .5rem;padding:.6rem .7rem;border-bottom:1px solid var(--tv-card-edge,#D9CDAF)}#cb .wq-t td{display:block;height:auto;padding:0;border:0;min-width:0}#cb .wq-t td.wq-c-st{grid-column:1;display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}#cb .wq-t td.wq-c-id{display:none}#cb .wq-t td.wq-c-act{grid-column:2;grid-row:1/3;align-self:start}#cb .wq-t td.wq-c-t{grid-column:1}#cb .wq-t td.wq-c-t .wq-tt{font-size:.95rem}#cb .wq-t td.wq-c-ro{grid-column:1/-1;display:flex;gap:.45rem;align-items:center;flex-wrap:wrap;font-size:.78rem;color:var(--tv-meta,#6B5B45)}#cb .wq-t td.wq-c-sg,#cb .wq-t td.wq-c-ar,#cb .wq-t td.wq-c-ag{display:none}#cb .wq-t td.wq-c-ss{grid-column:1/-1}#cb .wq-cm{display:inline-flex;gap:.3rem;white-space:nowrap}#cb .wq-sub{max-width:none;white-space:normal}#cb .wq-fl{position:fixed;left:3px;right:3px;top:auto;bottom:0;width:auto;border-radius:.8rem .8rem 0 0;max-height:80vh;overflow:auto}#cb .wq-am{position:fixed;left:3px!important;right:3px;bottom:0;top:auto!important;width:auto;border-radius:.8rem .8rem 0 0;max-height:80vh;overflow:auto}.wq-toast{left:.5rem;right:.5rem;bottom:.5rem;max-width:none}}@media (min-width:768px){#cb .wq-cm,#cb .wq-t td.wq-c-ss{display:none}#cb .wq-t .wq-id-p{display:none}}</style>'; $css = true;
    return $style . '<section class="ak-card tv-bleed cb-box cb-wq" id="cb-wq" data-copy="Work queue">'
        . '<h3 class="cb-title">Work queue <small>what we found needs doing, so nothing is forgotten</small></h3>'
        . '<div class="wq-top">' . tv_score_gauge($score, $label, $stage) . '<div class="wq-read">' . tv_score_stage_pill($stage)
        . '<p class="wq-r1"><b>' . $e($q['reading_text']) . '</b> · ' . $e($sum) . '</p>' . ($q['target_approved'] ? '<p class="wq-why2">' . $e(ucfirst($q['stage']) . ': ' . $q['why']) . '.</p>' : '') . $target . '</div></div>'
        . tv_cb_wq_batch($pdo, $active)
        . $tbar
        . $intake . $form . $list . $done . '</section>'
        // a task's page: its panel beside the section, so reading the section again leaves an open page in place
        . '<aside class="cb-sp wqp-sp" id="cb-sp-wq" role="dialog" aria-label="A Work queue task" hidden><button type="button" class="cb-spx" data-cb-spx aria-label="Close">×</button><div class="wqp-body"><p class="ak-note">Its scope, priority and steps load as this opens.</p></div></aside>';
}

/**
 * Create new ticket's conversations (TicketIntake): those still being talked through, and those approved or discarded in the
 * last day with their Undo, so a conversation left open is never lost (R26) and every approval has its way back (R23).
 */
function tv_cb_wq_drafts(PDO $pdo): string
{
    $e = 'tv_w_e';
    if (!class_exists('TicketIntake')) return '';
    try { $ds = TicketIntake::recent($pdo); } catch (Throwable $x) { return '<p data-tv-status="bad" data-tv-label="Couldn\'t read the conversations:">' . $e($x->getMessage()) . ' Reload the page to try again.</p>'; }
    if (!$ds) return '';
    $open = count(array_filter($ds, fn ($d) => $d['state'] === 'draft'));
    $li = '';
    foreach ($ds as $d) {
        $id = (int) $d['id']; $nm = TicketIntake::INTENTS[(string) $d['intent']][0] ?? '';
        $when = '<time datetime="' . $e(gmdate('c', (int) strtotime($d['updated_at'] . ' UTC'))) . '" data-tv-time>' . $e(gmdate('M j, H:i', (int) strtotime($d['updated_at'] . ' UTC'))) . ' UTC</time>';
        $state = $d['state'] === 'draft' ? 'Being talked through, not queued · ' . $when : ($d['state'] === 'queued' ? 'Approved: <a href="#wq-' . (int) $d['task_id'] . '">task #' . (int) $d['task_id'] . '</a> · ' . $when : 'Discarded, nothing queued · ' . $when);
        $btn = $d['state'] === 'draft' ? '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqi="open" data-id="' . $id . '">Open the conversation</button>'
            : '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqi="undo" data-id="' . $id . '">Undo</button>';
        $li .= '<li><span><b>#' . $id . '</b> · ' . $e($nm) . ' · ' . $e((string) $d['what']) . '<br><small class="wq-meta">' . $state . '</small></span>' . $btn . '</li>';
    }
    return '<details class="wqi-drafts"' . ($open ? ' open' : '') . '><summary>New tickets: ' . $open . ' being talked through' . (count($ds) > $open ? ', ' . (count($ds) - $open) . ' approved or discarded today' : '') . '</summary><ul class="wqi-dl">' . $li . '</ul></details>';
}

/**
 * One conversation (Create new ticket, the A-fix): the thread with the Project Manager, a reply box with files and screenshots,
 * what the PM understood (tier, where it goes in plain words, goal, Done when; the rest folded under Adjust, each field
 * editable), its conflicts, and the Founder's Approve. Nothing is queued or claimed until then; Undo on its state line (R23);
 * Close and Discard as ways back.
 */
function tv_cb_wq_intake(PDO $pdo, array $d): string
{
    $e = 'tv_w_e'; $id = (int) $d['id']; $in = TicketIntake::INTENTS[(string) $d['intent']] ?? ['', '', '', null];
    $t = fn ($at, $tz = '') => '<time datetime="' . $e(gmdate('c', (int) strtotime($at . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($at . ' UTC'))) . ' UTC</time>';
    $h = '<button type="button" class="cb-spx wq-x" data-wqi="close" aria-label="Close the conversation (it is kept)" title="Close the conversation (it is kept)">×</button>'
        . '<h4>' . $e((string) $d['what']) . '</h4><p class="wq-meta">#' . $id . ' · ' . $e($in[0]) . ' · started by ' . $e((string) $d['who']) . ', ' . $t((string) $d['at'], (string) $d['tz']) . '</p>';
    $undo = '<button type="button" class="cbg-b cbg-sm cbg-o" data-wqi="undo" data-id="' . $id . '">Undo</button>';
    if ($d['state'] === 'queued') return $h . '<div class="cbg-acts"><p data-tv-status="ok" data-tv-label="Approved:">It is <a href="#wq-' . (int) $d['task_id'] . '">task #' . (int) $d['task_id'] . '</a> in the queue, at its first stage. Undo takes it back out for a day, while nobody has started it.</p>' . $undo . '</div>';
    if ($d['state'] === 'discarded') return $h . '<div class="cbg-acts"><p data-tv-status="info" data-tv-label="Discarded:">Nothing was queued. Undo brings the conversation back.</p>' . $undo . '</div>';
    $founder = class_exists('Access') ? Access::isFounder() : false;
    $h .= '<div class="cbg-acts"><p data-tv-status="info" data-tv-label="Not queued:" data-tv-keep>Nothing is queued or claimed until the Founder approves it.' . ((string) $d['last_act'] !== '' ? ' Last: ' . $e((string) $d['last_act']) . '.' : '') . '</p>' . ((string) $d['prev'] !== '' ? $undo : '') . '</div>';
    // the conversation
    $li = '';
    foreach (TicketIntake::thread($pdo, $id) as $m) {
        $role = (string) $m['role'];
        $by = $role === 'pm' ? 'Project Manager · ' . ((int) $m['ai'] ? 'worded by Claude, $' . number_format((int) $m['cost_micros'] / 1e6, 4) . ' counted in the AI cap' : 'its rules, $0') : $e((string) $m['who']);
        $li .= '<li class="wqi-m wqi-m-' . $e($role) . '">' . ($role === 'file' ? '<p>File added: ' . $e((string) $m['body']) . '</p>' : '<p>' . $e((string) $m['body']) . '</p>') . '<small>' . $by . ' · ' . $t((string) $m['at'], (string) $m['tz']) . '</small></li>';
    }
    $h .= '<h5>Conversation</h5><ul class="wqi-th" aria-live="polite">' . $li . '</ul>'
        . '<form class="wqi-say" data-wqi-say data-id="' . $id . '"><label>Reply to the Project Manager<textarea name="words" rows="3" maxlength="20000" required data-spell placeholder="answer its questions, or add anything it should know"></textarea></label>'
        . '<div class="wqi-acts"><button type="submit" class="cbg-b cbg-o">Send</button><label class="wqi-up">Add files or screenshots<input type="file" accept=".md,.txt,.pdf,.docx,.png,.jpg,.jpeg,.webp,.gif" multiple data-wqi-file data-id="' . $id . '"></label></div></form>';
    $refs = TicketIntake::refs($pdo, $id);
    if ($refs) $h .= '<ul class="wqi-refs">' . implode('', array_map(fn ($r) => '<li><span>' . $e((string) $r['name']) . ' <small class="wq-meta">' . $e((int) $r['size'] >= 1048576 ? round((int) $r['size'] / 1048576, 1) . ' MB' : max(1, (int) round((int) $r['size'] / 1024)) . ' KB') . ' · ' . ((int) $r['read_ok'] ? 'read for the plan and conflicts' : 'kept, its words not read') . '</small></span><button type="button" class="cbg-ic" data-wqi="refrm" data-id="' . $id . '" data-ref="' . (int) $r['id'] . '" title="' . $e('Remove ' . $r['name']) . '" aria-label="' . $e('Remove ' . $r['name']) . '">' . tv_icon('trash', 'cbg-svg') . '</button></li>', $refs)) . '</ul>';
    // what the PM understood: the area in plain words (no raw gauge list), the rest under Adjust
    $areaNm = TicketIntake::AREAS[(string) $d['gauge']] ?? null;
    if ($areaNm === null) { $pl = function_exists('tv_cb_wq_places') ? tv_cb_wq_places($pdo, []) : []; $areaNm = [(string) ($pl[(string) $d['gauge']][1] ?? $d['gauge']), (string) ($pl[(string) $d['gauge']][0] ?? '')]; }
    $u = fn ($k, $v) => '<div><dt>' . $e($k) . '</dt><dd>' . $e($v) . '</dd></div>';
    $h .= '<h5>What the Project Manager understood</h5><dl class="wqi-u">' . $u('Tier', TicketIntake::TIERS[(int) ($d['tier'] ?: 2)] ?? '') . $u('Where it goes', $areaNm[0] . ($areaNm[1] !== '' ? ': ' . $areaNm[1] : ''))
        . $u('Goal', (string) $d['goal']) . $u('Done when', (string) $d['done_when']) . ((string) $d['adrs'] !== '' ? $u('Decisions', str_replace(',', ', ', (string) $d['adrs'])) : '') . '</dl>';
    $kinds = ['rule' => 'Rule', 'adr' => 'Decision', 'set' => 'Already set?', 'claim' => 'Checked out'];
    $cf = (array) $d['conflicts'];
    $h .= '<h5>Conflicts and what is already set</h5>' . ($cf ? '<ul class="wqi-cf">' . implode('', array_map(fn ($c) => '<li><span class="wqi-k wqi-k-' . $e((string) $c['kind']) . '">' . $e($kinds[(string) $c['kind']] ?? 'Check') . '</span><span>' . $e((string) $c['what']) . ((string) ($c['src'] ?? '') !== '' ? ' <small class="wq-meta">' . $e((string) $c['src']) . '</small>' : '') . '</span></li>', $cf)) . '</ul>'
        : '<p data-tv-status="ok" data-tv-label="None found:">No decision, rule or active check-out claim conflicts with what has been said.</p>');
    // Adjust: every field, the area as a grouped choice said in plain words
    $tiers = implode('', array_map(fn ($k, $v) => '<option value="' . $k . '"' . ((int) $d['tier'] === $k ? ' selected' : '') . '>' . $e($v) . '</option>', array_keys(TicketIntake::TIERS), TicketIntake::TIERS));
    $og = '<optgroup label="By its Type">' . implode('', array_map(fn ($k, $v) => '<option value="' . $e($k) . '"' . ((string) $d['gauge'] === $k ? ' selected' : '') . '>' . $e($v[0] . ': ' . $v[1]) . '</option>', array_keys(TicketIntake::AREAS), TicketIntake::AREAS)) . '</optgroup>';
    $grp = ['Development gauges' => 'What the build is measured by', 'Runtime gauges' => 'What the live site is measured by'];
    $pl = function_exists('tv_cb_wq_places') ? tv_cb_wq_places($pdo, []) : [];
    foreach ($grp as $gn => $say) { $o = ''; foreach ($pl as $k => [$g, $title]) if ($g === $gn) $o .= '<option value="' . $e($k) . '"' . ((string) $d['gauge'] === $k ? ' selected' : '') . '>' . $e($title) . '</option>';
        if ($o !== '') $og .= '<optgroup label="' . $e($say) . '">' . $o . '</optgroup>'; }
    $ta = fn ($k, $label, $rows = 3) => '<label>' . $e($label) . '<textarea name="' . $k . '" rows="' . $rows . '" maxlength="4000" data-spell>' . $e((string) ($d[$k] ?? '')) . '</textarea></label>';
    $h .= '<details class="wqi-adj"><summary>Adjust what it understood</summary><form class="wqi-plan" data-wqi-plan data-id="' . $id . '">'
        . '<label>Tier<select name="tier">' . $tiers . '</select></label>'
        . ((string) $d['territory'] !== '' ? '<p class="wq-meta">Its words or targets name a high-risk territory: ' . $e(GaugeTasks::BOUNDARIES[(string) $d['territory']] ?? (string) $d['territory']) . ' (decisions/0180 §4). The ticket carries the flag for an executive to check.</p>' : '')
        . '<label>Where it goes<select name="gauge">' . $og . '</select></label>'
        . '<label>Goal<input name="goal" maxlength="2000" required data-spell value="' . $e((string) $d['goal']) . '"></label>'
        . $ta('in_scope', 'Scope', 2) . $ta('out_scope', 'Boundaries (out of scope)') . $ta('needs', 'Needs') . $ta('checks', 'Checks') . $ta('done_when', 'Done when', 2)
        . '<label>Decisions it rests on<input name="adrs" maxlength="255" spellcheck="false" value="' . $e(str_replace(',', ', ', (string) $d['adrs'])) . '" placeholder="e.g. 0179, 0180"></label>'
        . '<div class="wqi-acts"><button type="submit" class="cbg-b cbg-o">Save changes</button><small class="wq-meta">What you set here stays as you set it while the conversation goes on.</small></div></form></details>';
    $h .= '<div class="wqi-acts"><button type="button" class="cbg-b" data-wqi="approve" data-id="' . $id . '"' . ($founder ? '' : ' disabled title="Only the Founder approves a new ticket into the queue, signed in with the Founder\'s own login (decisions/0180\'s note of 2026-12-02)"') . '>' . tv_icon('check', 'cbg-svg') . ' Approve and queue it</button>'
        . '<button type="button" class="cbg-b cbg-o" data-wqi="discard" data-id="' . $id . '">' . tv_icon('trash', 'cbg-svg') . ' Discard</button></div>'
        . ($founder ? '' : '<p class="wq-meta">Only the Founder approves it into the queue. It stays here, under New tickets, until then.</p>');
    return $h;
}

function tv_cb_development(PDO $pdo, callable $btn): string
{
    $e = 'tv_w_e';
    $h = '<section class="cb-view" id="cb-dev">';
    $panels = '';
    if (!class_exists('ControlGauges')) $h .= '<p data-tv-status="bad" data-tv-label="Gauges not installed:">The gauges\' reader (app/lib/ControlGauges.php) isn\'t on the site.</p>';
    else {
        try { $ds = ControlGauges::development($pdo); } catch (Throwable $x) { $ds = null; $h .= '<p data-tv-status="bad" data-tv-label="Couldn\'t read the gauges:">' . $e($x->getMessage()) . ' Reload the page to try again.</p>'; }
        if (is_array($ds)) {
            $cards = []; $side = [];
            foreach ($ds as $g) {
                $id = (string) preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($g['id'] ?? 'd')); $pid = 'cb-sp-d-' . $id; $title = (string) ($g['title'] ?? $id);
                $signed = !empty($g['signed']);
                // Planning at 0 until Jason signs off the configuration ("initially 0", Jason, 2026-11-22; gauge-lifecycle.md §3, the rule's first step)
                $stage = $signed ? tv_cb_gstage($g) : 'planning';
                $score = $signed ? (float) ($g['score'] ?? 0) : 0.0;
                $items = (int) ($g['items'] ?? 0); $crit = (int) ($g['criteria'] ?? 0); $met = (int) ($g['met'] ?? 0);
                $line = trim((string) ($g['text'] ?? '')) !== '' ? (string) $g['text'] : (!$signed ? ($items || $crit ? 'configuration drafted: ' . $items . ' item' . ($items === 1 ? '' : 's') . ', ' . $crit . ' criteri' . ($crit === 1 ? 'on' : 'a') . ', awaiting sign-off' : 'no configuration yet')
                    : $met . ' of ' . $crit . ' criteri' . ($crit === 1 ? 'on' : 'a') . ' met, over ' . $items . ' item' . ($items === 1 ? '' : 's'));
                $prev = $g['preview'] ?? null;
                $nc = (array) ($g['no_check'] ?? []);
                $sd = trim((string) ($g['side'] ?? '')); $side[$sd] = true;
                $glabel = $title . ': ' . number_format($score, 0) . ' percent, ' . TV_SG_STAGES[$stage][0];
                $cards[$sd] = ($cards[$sd] ?? '') . '<article class="cb-gc cb-dc" id="cb-d-' . $e($id) . '" data-copy="' . $e($title) . '" data-stage="' . $e($stage) . '">'
                    . '<button type="button" class="cb-gopen" data-cb-sp="' . $e($pid . '-snap') . '" aria-label="' . $e('Open ' . $title . ': ' . TV_SG_STAGES[$stage][0] . ', its items') . '">'
                    . '<span class="cb-gh">' . $e($title) . '</span>' . tv_score_gauge($score, $glabel, $stage) . '<span class="cb-gst">' . tv_score_stage_pill($stage) . '</span>'
                    . '<span class="cb-dl1">' . $e($line) . '</span></button>'
                    . (!$signed && $prev !== null ? '<details class="cb-prev"><summary>Preview with the draft configuration</summary><p>' . $e(number_format((float) $prev, 0)) . '% if the draft were signed off' . (!empty($g['preview_stage']) ? ' (' . $e((string) $g['preview_stage']) . ')' : '') . ', with the criteria from the page audit. A preview only: the gauge stays at 0 until Jason signs it off.</p></details>' : '')
                    . ($nc ? '<span class="cb-nochk">no check yet: ' . $e(implode(', ', $nc)) . '</span>' : '')
                    . '<div class="cb-gb">' . tv_cb_drill_btns($pid) . '</div><div class="cb-gcopy" data-copy-at></div></article>';
                // its panel: its stage and why, its items by status (loaded as it opens), its three paths (gauge-lifecycle.md §3, §4)
                $panels .= '<aside class="cb-sp" id="' . $e($pid . '-snap') . '" role="dialog" aria-label="' . $e($title) . '" hidden data-copy="' . $e($title) . '">'
                    . '<button type="button" class="cb-spx" data-cb-spx aria-label="Close">×</button><p class="cb-crumb">Development' . ($sd !== '' ? ' · ' . $e($sd) : '') . '</p><h3 class="cb-title">' . $e($title) . '</h3>'
                    . '<div class="cb-gbig">' . tv_score_gauge($score, $glabel, $stage, ['big' => true]) . tv_score_stage_pill($stage) . '</div>'
                    . '<p class="cbg-top">' . ($signed ? $e($line) : ($prev !== null ? $e(number_format((float) $prev, 0)) . '% once you approve the draft' : 'no configuration yet')) . '<br>What moves it: <b>' . $items . ' thing' . ($items === 1 ? '' : 's') . '</b></p>'
                    . tv_cb_gd_slot('development', (string) ($g['id'] ?? $id)) . '<div class="cb-acts">' . tv_cb_drill_btns($pid) . '</div></aside>'
                    . tv_cb_path_panels($pid, $title, (array) ($g['paths'] ?? []), $pid . '-snap');
            }
            $h .= tv_cb_workqueue($pdo);   // the Work queue first: what needs doing (Jason, 2026-11-24)
            $h .= '<section class="ak-card tv-bleed cb-box" data-copy="Development: the 16 gauges"><h3 class="cb-title">Development <small>' . count($ds) . ' gauges; each starts at 0 in Planning, its configuration signed off by Jason</small></h3>'
                . '<p class="ak-note">The score is the share of the gauge\'s configured criteria that are met; the word under it is the stage of the work. A criterion with no check yet counts as unmet. Site health\'s findings are <a class="underline" href="#site-health" data-cb-go="site-health">below</a>: the audit\'s view, which feeds each gauge\'s "checked".</p>'
                . implode('', array_map(fn ($sd) => ($sd !== '' && count($side) > 1 ? '<h4 class="cb-h4">' . $e($sd) . '</h4>' : '') . '<div class="cb-gg">' . $cards[$sd] . '</div>', array_keys($cards))) . '</section>';   // Front end (6) and Back end (10), as the inventory has them (board/README.md "Development gauges")
        }
    }
    return $h . tv_cb_site_health($pdo) . '<div class="cb-sps">' . $panels . '</div></section>';
}

/**
 * Site health's list on the board (check-register.md, "Site health: one notification path", Jason 2026-11-22: "its list
 * stays as the audit's view, reached from a gauge's drill-down"): moved from Pulse's Site health case (SiteHealth::steps).
 * Each open finding, most paths blocked first (SiteHealth::open), folded under its count (#201), with the case's actions kept: Mark fixed, Set aside (with
 * why), Check again (reads the newest), Run the checks now; through Pulse's own manage actions for sitehealth:open.
 */
function tv_cb_site_health(PDO $pdo): string
{
    $e = 'tv_w_e';
    $h = '<section class="ak-card tv-bleed cb-panel" id="site-health" data-copy="Site health"><h3 class="cb-title">Site health <small>the site audit\'s open findings, most paths blocked first</small></h3>';
    $b = fn (string $what, string $label, bool $ok, string $why, array $at = []) => '<button type="button" class="ak-b cb-xs" data-cb-sh="' . $e($what) . '"' . ($ok ? '' : ' disabled title="' . $e($why) . '"')
        . implode('', array_map(fn ($k, $v) => ' ' . $k . '="' . $e($v) . '"', array_keys($at), $at)) . '>' . $e($label) . '</button>';
    try {
        require_once __DIR__ . '/../lib/SiteHealth.php';
        if (!SiteHealth::on($pdo)) return $h . '<p data-tv-status="info" data-tv-label="Switched off:">Site health is off (its switch, site_health, on <a class="underline" href="/admin/config/switches" data-peek-frame>Switches</a>), so the audit\'s findings aren\'t read here.</p></section>';
        $d = SiteHealth::load($pdo);
    } catch (Throwable $x) { $d = ['ok' => false, 'findings' => [], 'error' => $x->getMessage(), 'at' => '', 'run_url' => '']; }
    $canMark = true; $whyMark = '';
    try { require_once __DIR__ . '/Access.php'; [$canMark, $whyMark] = Access::can('insights/site_health.decide', ['min' => 'staff', 'depts' => ['eng', 'ops']]); $whyMark = ($whyMark ?: 'Your role can\'t record site health findings') . '.'; } catch (Throwable $x) {}
    $again = $b('sh_refresh', 'Check again', true, '');
    if (!$d['ok'] && !$d['findings']) return $h . '<p data-tv-status="bad" data-tv-label="Couldn\'t read the findings:">' . $e((string) $d['error']) . ' The list fills in once they can be read.</p><div class="cb-acts">' . $again . '</div></section>';
    $open = SiteHealth::open($pdo, $d);
    $h .= '<p class="ak-note">From the site audit' . ($d['at'] !== '' ? ' of ' . tv_cb_at((int) strtotime((string) $d['at'])) : '') . ($d['error'] !== '' ? '. Newer findings couldn\'t be read: ' . $e((string) $d['error']) : '') . '. Each finding is a Work-queue ticket in its owning lane (the Release & QA Engineering Lead\'s when no area owns it), triaged by that lane\'s manager; a check that stopped running is a warning in the alarms.</p>';
    if (!$open) $h .= '<p data-tv-status="ok" data-tv-label="All clear:">No open finding.</p>';
    else {
        // folded under its count (#201: notices to the Founder only when he must act, queue move 110); its tickets are the lane's
        $nb = count(array_filter($open, fn ($f) => (int) $f['blocks'] > 0));
        $h .= '<details class="cb-shf"><summary>' . count($open) . ' open finding' . (count($open) === 1 ? '' : 's') . ($nb ? ', ' . $nb . ' in someone\'s way' : '') . ' · each a ticket in its owning lane</summary><ul class="cb-shl">';
        foreach ($open as $f) {
            $page = str_starts_with((string) $f['page'], '/') ? (string) $f['page'] : '';
            $links = ($page !== '' ? '<a class="underline" href="' . $e($page) . '" data-peek-frame>the page</a>' : '') . ($f['shot_url'] !== '' ? ' <a class="underline" href="' . $e($f['shot_url']) . '" target="_blank" rel="noopener">the screenshot ↗</a>' : '')
                . ($f['proposal_url'] !== '' ? ' <a class="underline" href="' . $e($f['proposal_url']) . '" target="_blank" rel="noopener">proposal ' . $e((string) $f['proposal']) . ' ↗</a>' : '');
            $h .= '<li id="site-health-' . $e((string) $f['id']) . '"><div><span class="cb-pill cb-pill-' . ($f['severity'] === 'update' ? 'new' : ($f['severity'] === 'critical' ? 'bad' : 'warn')) . '">' . $e(ucfirst((string) $f['severity'])) . '</span> '
                . '<b>' . $e(($f['rule'] !== '' ? $f['rule'] . ': ' : '') . $f['title']) . '</b></div>'
                . '<div class="cb-shd">' . $e((string) $f['detail']) . '</div>'
                . '<div><small>' . ($f['blocks'] ? 'In the way of ' . (int) $f['blocks'] . ' path' . ((int) $f['blocks'] === 1 ? '' : 's') . ($f['paths'] ? ' (' . $e(implode(', ', array_slice((array) $f['paths'], 0, 4))) . ')' : '') . ' · ' : 'No path blocked · ')
                . ($f['first_seen'] !== '' ? 'first seen ' . tv_cb_at((int) strtotime((string) $f['first_seen'])) : 'first seen: not said') . ($f['who'] ? ' · seen as ' . $e(implode(', ', (array) $f['who'])) : '') . '</small></div>'
                . ($links !== '' ? '<div><small>' . $links . '</small></div>' : '')
                . '<div class="cb-acts">' . $b('sh_mark:' . $f['id'], 'Mark fixed', (bool) $canMark, (string) $whyMark, ['data-state' => 'fixed', 'data-confirm' => 'Mark it fixed? It stays off the list unless the next audit run still finds it.', 'data-yes' => 'Mark fixed'])
                . $b('sh_mark:' . $f['id'], 'Set aside', (bool) $canMark, (string) $whyMark, ['data-state' => 'aside', 'data-ask' => 'Why is it fine as it is? (The next review reads it.)']) . '</div></li>';
        }
        $h .= '</ul></details>';
    }
    return $h . '<div class="cb-acts">' . $again . $b('sh_run:site-checks', 'Run the checks now', true, '', ['data-confirm' => 'Ask GitHub to run the browser checks and the paths now? About 15 minutes.', 'data-yes' => 'Run them'])
        . '<a class="ak-b cb-xs" href="' . $e(SiteHealth::PATHS_PAGE) . '" target="_blank" rel="noopener">Every path ↗</a></div></section>';
// ---- lines 2445-2520 ----
function tv_admin_mod_control(PDO $pdo): string
{
    if (($_GET['show'] ?? '') === 'osm-statement') return tv_cb_statement_osm();
    $e = 'tv_w_e';
    [$can, $why] = ControlBoard::can();
    if (!$can) return '<p data-tv-status="info" data-tv-label="Not for your role:">' . $e((string) $why) . '. The System Control Board is for executives: ask one, or write to support@traversence.com.</p>';
    // a process's own page (decisions/0171 §12): /admin/config/control/<kind>-<name> (wf-W1, svc-anthropic), opened as a
    // drawer from its row; the board drawn for that one process, with its alarms, its logbook and its report
    $focus = '';
    if (preg_match('/^([a-z]{1,5})[-:]([A-Za-z0-9_.-]{1,60})$/', (string) ($_GET['proc'] ?? ''), $gm)) $focus = $gm[1] . ':' . $gm[2];   // a part opened from the table, in a drawer
    if (preg_match('#^/admin/config/control/([a-z]{1,5})[-:]([A-Za-z0-9_.-]{1,60})(?:[/?\#]|$)#', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) . '/', $fm)) $focus = $fm[1] . ':' . $fm[2];
    // a report, as a section of the board (decisions/0171 §11, release 5b): a query on config/control, never a page of its own
    if (isset($_GET['wqtask'])) return tv_cb_wq_page($pdo, (int) $_GET['wqtask']);
    if (isset($_GET['wqdraft'])) {   // Create new ticket: a conversation's panel, fetched as it opens and after each step (TicketIntake)
        require_once __DIR__ . '/../lib/TicketIntake.php'; if (is_file(__DIR__ . '/Access.php')) require_once __DIR__ . '/Access.php'; $dr = TicketIntake::get($pdo, (int) $_GET['wqdraft']);
        return '<div id="cb"><div id="cb-wqi">' . ($dr ? tv_cb_wq_intake($pdo, $dr) : '<p data-tv-status="info" data-tv-label="Not found:">Conversation #' . (int) $_GET['wqdraft'] . ' isn\'t here any more. Close this and choose Create new ticket again.</p>') . '</div></div>'; }   // a Work queue task's page for its panel, fetched as it opens
    if (isset($_GET['gauge'])) return tv_cb_gauge_detail($pdo, (string) $_GET['gauge']);   // a gauge's detail for its panel, fetched as it opens
    if (isset($_GET['ir'])) return tv_cb_ir_page($pdo, (int) $_GET['ir'], (string) ($_SESSION['csrf_token'] ?? ''));   // an Incident Report's page (03 §7)
    if (isset($_GET['report'])) return tv_cb_report_page($pdo, (string) $_GET['report'], (string) ($_GET['range'] ?? 'day'), (string) ($_SESSION['csrf_token'] ?? ''));
    require_once __DIR__ . '/../lib/SystemStart.php';
    require_once __DIR__ . '/../lib/Preflight.php';
    require_once __DIR__ . '/../lib/Staging.php';
    [$canRun, $whyRun] = SystemStart::can();
    [$canPf, $whyPf] = Preflight::can();
    $staging = Staging::here();
    $csrf = (string) ($_SESSION['csrf_token'] ?? '');
    $btn = function (string $act, string $label, bool $ok, string $why, string $id = '', array $attr = []) use ($e): string {
        $cls = $attr['class'] ?? 'ak-b'; unset($attr['class']);
        $a = ''; foreach ($attr as $k => $v) $a .= ' ' . $k . '="' . $e($v) . '"';
        return '<button type="button" class="' . $e($cls) . '" data-cb="' . $e($act) . '"' . ($id !== '' ? ' data-cb-id="' . $e($id) . '"' : '') . ($ok ? $a : ' disabled title="' . $e($why) . '"') . '>' . $e($label) . '</button>';
    };
    ControlBoard::settle($pdo);
    [$stage, $stageWords] = ControlBoard::stage($pdo);
    $wNo = $staging ? 'Nothing runs on staging: these work on the live site.' : $whyRun;

    // every process, read once
    $res = Preflight::results($pdo);
    $by = tv_cb_by_system($pdo, $res);
    $siteNeeds = ControlBoard::needs($res, array_keys(array_filter(Preflight::NEEDS, fn ($n) => $n[0] === 'siteneeds')));
    $core = ControlBoard::core($res);
    $lastAt = 0; foreach ($res as $r) $lastAt = max($lastAt, (int) ($r['at'] ?? 0));
    $pid = fn (string $id) => 'cb-p-' . str_replace(':', '-', $id);

    $h = '<div id="cb" data-csrf="' . $e($csrf) . '"' . ($focus === '' ? ' data-tab="deliver"' : '') . '>';

    // ---- the alarms first: the board's queue (decisions/0171 §7, release 3a), and what the result line says
    // open alarms only (Jason, 2026-11-19: "if alarms are cleared they should not be present, moved to log"): a cleared one
    // is in the logbook (written when it clears) and in the Alarms table; nothing waits to be marked Seen
    $alarms = array_values(array_filter(ControlAlarms::list($pdo), fn ($x) => $x['cleared_at'] === null)); $ac = ControlAlarms::counts($pdo);
    $names = []; foreach ($by as $rowsN) foreach ($rowsN as $idN => $pN) $names[$idN] = $pN['name'];
    $open = array_values(array_filter($alarms, fn ($x) => $x['cleared_at'] === null));
    if ($focus !== '' && !isset($names[$focus])) return $h . '<p data-tv-status="info" data-tv-label="Not found:">There\'s no process called ' . $e($focus) . ' on the board. <a class="underline" href="/admin/config/control">Open the board</a> to see every process.</p></div>';
    if ($focus !== '') {   // the process's page: its name, then its alarms, its row (open), its logbook and its report
        $mineAll = array_values(array_filter($alarms, fn ($x) => $x['proc'] === $focus && $x['cleared_at'] === null));
        $h .= '<p class="cb-rback"><a href="/admin/config/control" class="underline">← The board</a></p><h2 class="ak-h">' . $e($names[$focus]) . '</h2>'
            . ($mineAll ? tv_cb_alarms($mineAll, ['open' => count($mineAll)] + array_count_values(array_column($mineAll, 'level')) + ['trip' => 0, 'warning' => 0, 'notice' => 0], $names, $pid, $canPf, (string) $whyPf, $btn, [], $focus) : '<p data-tv-status="ok" data-tv-label="No alarm:">Nothing is open for it now.</p>');
        if (str_starts_with($focus, 'wf:')) $h .= tv_cb_steps($pdo, substr($focus, 3), $res, $btn);   // its steps and their switches (0175 §6)
    }
    if ($focus === '') {
    // ---- the result line (Jason, 2026-11-18: "a result notice from a procedure where within the notice I should be able
    // to go to the report or section to further review"): the procedure and its time, what it found, each name opening its
    // alarm, the report in a drawer, and running it again in place; older than an hour, it says so
    $coreBad = array_filter($core, fn ($c) => $c[1] === 'bad');
    $runAt = 0; try { $runAt = (int) (Preflight::summary($pdo)['at'] ?? 0); } catch (Throwable $x) {}
    $pfOpen = array_values(array_filter($open, fn ($x) => str_starts_with((string) $x['akey'], 'pf:') && $x['level'] !== 'notice'));
    $go = fn (array $x) => '<a href="#cb-alarm-' . (int) $x['id'] . '" data-cb-go="cb-alarm-' . (int) $x['id'] . '" class="underline">' . $e($names[$x['proc']] ?? preg_replace('/:.*$/', '', (string) $x['title'])) . '</a>';
    $pfNames = []; foreach ($pfOpen as $x) { $nm = $names[$x['proc']] ?? (string) $x['proc']; if (!isset($pfNames[$nm])) $pfNames[$nm] = $go($x); }
    $old = $runAt && time() - $runAt > 3600;
    $result = $stage === 'shutdown' ? ['off', 'Stopped: the master switch is off.']
        : ($coreBad ? ['bad', 'A core host is down: everything holds.'] : null);
    // the top line is live diagnostics: what's paused now, by the system or a person, and why, each opening its fix in the
    // side panel (0175's note: "once something is active it is not longer preflight, it is diagnostics"; "The board's top
    // line becomes live diagnostics … No stale snapshot"). The pre-flight's result moves to the Start-up stage, below.
    // the opening view (step3/board/index.html, approved 2026-11-22; Jason's ruling of 2026-11-23, 03 §27): "What's wrong now"
    // as one row of chips, each a small list whose items open their part; the rail of views on the left; the board's parts
    // in the main column. The strip and the three boxes that stood here are the Paused now page, reached from its chip.
