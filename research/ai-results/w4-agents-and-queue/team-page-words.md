The source has no sentence that mentions "Brief A". The changes below cover the daily-batch sentences.

## `handoffs/team-rules/build/app/admin/team-console.php`

```php
<?php
// app/admin/team-console.php — System Configuration → Team's head (decisions/0179's Piece 2, P2-3; Jason, 2026-11-25: "The team
// decision tree is what I need to approve for agents to begin assuming full capacity"; 0179's note on how the Team's capacity
// grows): the decision tree in plain words, drawn from the runner's own constants (TeamRunner: STEPS, STEP_AT, CEILINGS,
// TERRITORIES, TIER5_WORDS, TIER1; decisions/0180's five tiers), never written beside them; Approve the decision tree (the Founder's, tied to the rules'
// fingerprint, so a wording fix keeps it and a rule change clears it); "Agents work up to", Planning until the Founder raises
// it, one stage at a time, each raise shown with its evidence lines and their readings; Confirmation waits for Piece 3.
declare(strict_types=1);

function tv_admin_mod_team(PDO $pdo): string
{
    if (!is_file(__DIR__ . '/../lib/TeamRunner.php')) return '';
    require_once __DIR__ . '/../lib/TeamRunner.php'; require_once __DIR__ . '/Access.php';
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    try { TeamRunner::ensure($pdo); } catch (Throwable $x) { return ''; }
    $tree = TeamRunner::treeApproval($pdo); $ceil = TeamRunner::ceiling($pdo); $founder = Access::isFounder();
    $noF = 'Only the Founder, signed in with the Founder\'s own staff login (decisions/0180 §2)';
    $when = fn ($at, $tz = '') => $at ? '<time datetime="' . $e(gmdate('c', (int) strtotime($at . ' UTC'))) . '" data-tv-time' . ($tz !== '' ? ' data-tz="' . $e($tz) . '"' : '') . '>' . $e(gmdate('M j, H:i', (int) strtotime($at . ' UTC'))) . ' UTC</time>' : '';
    $roles = []; foreach (TeamRoster::all($pdo) as $r) $roles[$r['slug']] = $r;
    $mode = ['act' => 'acts', 'propose' => 'proposes, a person accepts', 'off' => 'off'];
    // the decision tree, from the constants
    $h = '<section class="ak-card tv-bleed tm-head" id="tm-tree"><h3 class="tm-h">The decision tree <small>what the Team may do alone, and what comes to the Founder as a Founder ruling (decisions/0180)</small></h3>';
    $h .= '<ol class="tm-tiers"><li><b>Tier 1:</b> only the low-risk kinds (' . $e(trim(str_replace(['/\b(', ')\b/i', '|', 's?'], ['', '', ', ', ''], TeamRunner::TIER1))) . '). The Team may do it. It goes live once its checks pass: staging\'s checks and the before-and-after check. Only a data change that takes content off the site (a data_reason migration) waits for the Founder\'s daily batch.</li>'
        . '<li><b>Tier 2:</b> standard operations: everything that isn\'t clearly Tier 1 and touches no high-risk territory. The Team may prepare it. It too goes live once those checks pass (Jason, 2026-11-28); only a data_reason change waits for the Founder.</li>'
        . '<li><b>Tier 3:</b> middle-management triage: hand-offs between lanes, multi-file changes, diagnosis. The seven middle managers resolve it, run the Tier 2 work, or send it up. Their swimlanes come in the next release (R2).</li>'
        . '<li><b>Tier 4:</b> the executive suite: reviews every change that touches a high-risk territory, and runs the Prior Ruling Check before anything goes to the Founder. It comes in R3; until then such a change comes to the Founder.</li>'
        . '<li><b>Tier 5 · Founder ruling:</b> a change to these rules, the tiers, a role\'s permissions or a fence; amending a decision or new policy; an irreversible act; a deadlock; real money moving (never autonomous). Until R3, also every change that touches a high-risk territory, as a 4-part Decision Brief:<ul class="tm-areas">';
    foreach (TeamRunner::TERRITORIES as $k => $a) {
        $parts = array_filter(['libraries ' . implode(', ', $a['libs']), $a['tables'] ? 'tables ' . implode(', ', $a['tables']) : '', $a['paths'] ? 'pages ' . implode(', ', $a['paths']) : '', $a['jobs'] ? 'jobs ' . implode(', ', $a['jobs']) : '', $a['services'] ? 'services ' . implode(', ', $a['services']) : '', !empty($a['sql']) ? 'a migration that ' . implode(', ', array_map('strtolower', $a['sql'])) . 's (one that only adds a table, column or index doesn\'t)' : ''], fn ($x) => $x !== '' && $x !== 'libraries ');
        $h .= '<li><b>' . $e(GaugeTasks::BOUNDARIES[$k] ?? $k) . ':</b> ' . $e(implode('; ', $parts)) . '</li>';
    }
    $h .= '</ul>Words alone (' . $e(implode(', ', array_keys(TeamRunner::TIER5_WORDS))) . ' word lists) never make a finding a Founder ruling: they flag it Tier 2, "Words suggest a high-risk territory: a person checks".</li></ol>';
    $h .= '<div class="tm-scroll"><table class="tm-t"><thead><tr><th>Role and step</th>'; foreach (TeamRunner::CEILINGS as $c) $h .= '<th>Up to ' . $e($c[0]) . '</th>'; $h .= '</tr></thead><tbody>';
    foreach (TeamRunner::STEPS as $k => [$slug, $what]) {
        $h .= '<tr><td><b>' . $e($roles[$slug]['name'] ?? $slug) . '</b><br><small>' . $e($what) . '</small></td>';
        if (!TeamRunner::built($k)) { $h .= '<td colspan="' . count(TeamRunner::CEILINGS) . '"><small>Coming with its release: ' . $e(implode(', ', array_unique(array_map(fn ($m) => $mode[$m], TeamRunner::STEP_AT[$k])))) . ' once it is live. It does nothing until then.</small></td></tr>'; continue; }   // a rule listed for the Founder's one approval, its code not live yet
        foreach (array_keys(TeamRunner::CEILINGS) as $c) $h .= '<td' . ($c === $ceil ? ' class="tm-now"' : '') . '>' . $e($mode[TeamRunner::STEP_AT[$k][$c]] . ($c === 'confirmation' && TeamRunner::STEP_AT[$k][$c] === 'act' ? '; Tier 1 and 2 publish alone' : '')) . '</td>';
        $h .= '</tr>';
    }
    $h .= '</tbody></table></div><p class="tm-note"><b>Spending:</b> each role may spend $' . number_format(0, 2) . ' a month: no step calls paid AI or an outside service (Q4 B), so each step costs $0. <b>Always the Founder\'s:</b> every Founder ruling (Tier 5), approving the daily batch (only data changes that take content off the site wait for it), approving this tree, and raising how far agents work. Agents never work a ticket a person has, never take one themselves, never answer a Tier 3, never write over a person\'s words, and never call an outside service or paid AI.</p>';
    $fp = substr(TeamRunner::fingerprint($pdo), 0, 12);
    // what's the Founder's to press, in order (decisions/0179's notes, 2026-11-25 and 2026-11-26): only these start the agents
    $steps = [['Approve the decision tree', (bool) $tree], ['Raise to Building', in_array($ceil, ['building', 'implementation', 'confirmation'], true)], ['Raise to Implementation', in_array($ceil, ['implementation', 'confirmation'], true)]];
    $h .= '<p class="tm-note" id="tm-yours"><b>Yours to press, in order</b> (signed in with the Founder\'s own staff login): ' . implode(' → ', array_map(fn ($x) => ($x[1] ? '✓ ' : '') . $e($x[0]), $steps))
        . '. At Implementation, an agent\'s backend release goes live by itself once staging\'s checks and the before-and-after check pass, with Undo in the daily summary; anything reaching a public page waits for you.</p>';
    $h .= $tree ? '<p data-tv-status="ok" data-tv-label="Approved:">By ' . $e($tree['who']) . ', ' . $when($tree['at'], (string) $tree['tz']) . ' · rules fingerprint ' . $e($fp) . '. A wording fix keeps your approval; a change to any rule clears it and agents go back to Planning.</p>'
        : '<div class="tm-acts"><p data-tv-status="info" data-tv-keep data-tv-label="Not approved yet:">Agents work up to Planning until it is (rules fingerprint ' . $e($fp) . '). A wording fix keeps your approval; a change to any rule clears it.</p><button type="button" class="ak-b" data-tm="tree"' . ($founder ? '' : ' disabled title="' . $e($noF) . '"') . '>Approve the decision tree</button></div>';
    $h .= '</section>';
    // the ceiling
    $keys = array_keys(TeamRunner::CEILINGS); $i = array_search($ceil, $keys, true); $next = $keys[$i + 1] ?? '';
    $h .= '<section class="ak-card tv-bleed tm-head" id="tm-ceiling"><h3 class="tm-h">Agents work up to: ' . $e(TeamRunner::CEILINGS[$ceil][0]) . '</h3><p>' . $e(TeamRunner::CEILINGS[$ceil][1]) . '</p>';
    if ($next !== '') {
        $why = !$tree ? 'Approve the decision tree first' : (!$founder ? $noF : ($next === 'confirmation' ? TeamRunner::confirmationWaits($pdo) : ''));
        $h .= '<h4 class="tm-h4">To raise it to ' . $e(TeamRunner::CEILINGS[$next][0]) . ': the evidence <small>you judge it; there are no pass marks</small></h4><table class="tm-t tm-ev"><tbody>';
        foreach (TeamRunner::evidence($pdo, $next) as [$lb, $rd, $src]) $h .= '<tr><td><b>' . $e($lb) . '</b></td><td>' . $e($rd) . '</td><td><small>' . $e($src) . '</small></td></tr>';
        $h .= '</tbody></table><div class="tm-acts"><button type="button" class="ak-b" data-tm="ceiling" data-to="' . $e($next) . '"' . ($why !== '' ? ' disabled title="' . $e($why) . '"' : '') . '>Raise to ' . $e(TeamRunner::CEILINGS[$next][0]) . '</button>' . ($why !== '' ? '<small>' . $e($why) . '</small>' : '') . '</div>';
    }
    if ($i > 0) $h .= '<div class="tm-acts">' . implode('', array_map(fn ($k) => '<button type="button" class="ak-b" data-tm="ceiling" data-to="' . $e($k) . '"' . ($founder ? '' : ' disabled title="' . $e($noF) . '"') . '>Lower to ' . $e(TeamRunner::CEILINGS[$k][0]) . '</button>', array_slice($keys, 0, $i))) . '</div>';
    try { $st = $pdo->query("SELECT at, tz, what, who FROM control_log WHERE what LIKE 'Team setting:%' ORDER BY id DESC LIMIT 10"); $hist = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $x) { $hist = []; }
    $h .= '<details class="tm-hist"><summary>History</summary>' . ($hist ? '<ol>' . implode('', array_map(fn ($r) => '<li>' . $when($r['at'], (string) $r['tz']) . ' · ' . $e(preg_replace('/^Team setting:\s*/', '', $r['what'])) . ' <small>(' . $e($r['who']) . ')</small></li>', $hist)) . '</ol>' : '<p>No changes yet.</p>') . '</details></section>';
    // how far Implementation reaches (P3-6, the fence; decisions/0179's note "agents work on the backend first", Jason, 2026-11-26)
    $rch = TeamRunner::reach($pdo); $other = $rch === 'backend' ? 'everywhere' : 'backend';
    $h .= '<section class="ak-card tv-bleed tm-head" id="tm-reach"><h3 class="tm-h">How far Implementation reaches: ' . $e(TeamRunner::REACH[$rch][0]) . '</h3><p>' . $e(TeamRunner::REACH[$rch][1]) . '</p>'
        . '<p class="tm-note">Backend is every <code>/admin/</code> page, the site\'s internal code and the workers, where a change reaches no public page; the live mirror\'s reach map decides it. Changing this changes the decision tree\'s rules, so its approval is cleared.</p>'
        . '<div class="tm-acts"><button type="button" class="ak-b" data-tm="reach" data-to="' . $e($other) . '"' . ($founder ? '' : ' disabled title="' . $e($noF) . '"') . '>Change to ' . $e(TeamRunner::REACH[$other][0]) . '</button>' . ($founder ? '' : '<small>' . $e($noF) . '</small>') . '</div></section>';
    $h .= '<style>.tm-head{margin:0 0 .6rem}.tm-h{font:700 16px var(--tv-font-head,Georgia,serif);margin:0 0 .4rem}.tm-h small{font:400 12.5px var(--tv-font-ui,inherit);color:var(--tv-meta,#6b5d49)}.tm-h4{margin:.7rem 0 .3rem;font-size:14px}.tm-h4 small{font-weight:400;color:var(--tv-meta,#6b5d49)}'
        . '.tm-tiers,.tm-areas{margin:.2rem 0 .5rem;padding-left:1.2rem;font-size:13.5px}.tm-areas{font-size:12.5px}.tm-scroll{overflow-x:auto;max-width:100%}.tm-t{border-collapse:collapse;width:100%;font-size:13px;background:var(--tv-card-a,#F6F1E4)}.tm-t th,.tm-t td{border:1px solid var(--tv-line,#d8cdb4);padding:.35rem .45rem;text-align:left;vertical-align:top}'
        . '.tm-t small{color:var(--tv-meta,#6b5d49)}.tm-now{background:color-mix(in srgb,var(--tv-sage,#92BEA5) 30%,var(--tv-card-a,#F6F1E4));font-weight:600}.tm-note{font-size:13px}.tm-acts{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin:.5rem 0}.tm-acts small{font-size:12.5px;color:var(--tv-meta,#6b5d49)}.tm-hist{margin-top:.5rem;font-size:13px}'
        . '@media (max-width:767px){.tm-ev td:nth-child(3){display:none}}</style>';
    $h .= '<script>(function(){if(window.tvTeamHead)return;window.tvTeamHead=1;try{var said=JSON.parse(sessionStorage.getItem("tmSay")||"null");if(said){sessionStorage.removeItem("tmSay");var at=document.getElementById(said.id);setTimeout(function(){if(window.TvAsk)TvAsk.say(said.m,{anchor:at&&at.querySelector("h3")});if(at)at.scrollIntoView({block:"start"});},300);}}catch(x){}document.addEventListener("click",function(e){var b=e.target.closest("[data-tm]");if(!b||b.disabled)return;'
        . 'var tm=b.getAttribute("data-tm");var body={action:tm==="tree"?"teamtree":(tm==="reach"?"teamreach":"teamceiling"),to:b.getAttribute("data-to")||"",tz:(Intl.DateTimeFormat().resolvedOptions().timeZone||"")};if(window.TvAsk)TvAsk.busy(b,true);'
        . 'fetch("/api/auth/session.php",{credentials:"include"}).then(function(r){return r.json()}).then(function(s){return fetch("/admin/api/config/team",{method:"POST",credentials:"include",headers:{"Content-Type":"application/json","X-CSRF-Token":s.csrf_token||""},body:JSON.stringify(window.tvSafe?tvSafe(body):body)})})'
        . '.then(function(r){return r.json()}).then(function(j){if(window.TvAsk)TvAsk.busy(b,false);if(!j.ok){if(window.TvAsk)TvAsk.say((j.error&&j.error.message)||"It wasn\'t saved.",{anchor:b,bad:true});return;}'
        . 'var sec=b.closest("section");try{sessionStorage.setItem("tmSay",JSON.stringify({m:j.message||"Saved.",id:sec?sec.id:""}))}catch(x){}location.hash=sec?sec.id:"";location.reload();})'
        . '.catch(function(){if(window.TvAsk){TvAsk.busy(b,false);TvAsk.say("It wasn\'t saved: try again.",{anchor:b,bad:true});}});});})();</script>';
    return $h;
}
```

## `handoffs/team-rules/build/app/admin/control-console.php`

Only `tv_cb_wq_batch()` changes. Every line outside the function stays as attached. Drop this function in place of the old one to get the full file.

```php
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
```

## `tools/ruling1-words/ruling1_words_test.php`

```php
<?php
// Draft test: the Team and Control pages say ruling 1 (decisions/0179, 2026-11-28), never "waits for the batch" for every release.
// PHP 8.0. Run: php tools/ruling1-words/ruling1_words_test.php  (exit 0 = pass)
declare(strict_types=1);

$root = dirname(__DIR__, 2) . '/handoffs/team-rules/build/app/admin/';
$team = (string) file_get_contents($root . 'team-console.php');
$ctrl = (string) file_get_contents($root . 'control-console.php');
$fail = 0;
$check = function (bool $ok, string $what) use (&$fail): void { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };

foreach (['team-console.php' => $team, 'control-console.php' => $ctrl] as $f => $src) {
    $check($src !== '', $f . ' read');
    $check(@token_get_all($src) !== [], $f . ' tokenises');
    $check(!str_contains($src, 'Brief A'), $f . ' has no "Brief A" sentence');
}
// gone
$check(!str_contains($team, 'until then, in the batch the Founder approves'), 'Tier 1 no longer waits for the batch');
$check(!str_contains($team, 'until then, in the batch.'), 'Tier 2 no longer waits for the batch');
$check(!str_contains($team, 'With rule 2 on, it'), 'no "With rule 2 on" gate on Tier 1/2');
$check(!str_contains($ctrl, "' waiting for your OK'"), 'batch head no longer says every release waits for an OK');
$check(!str_contains($ctrl, 'Only the Founder approves the batch (decisions/0179 rule 1)'), 'old Approve-the-batch title gone');
// present
$check(str_contains($team, 'It goes live once its checks pass'), 'Tier 1 goes live on passing checks');
$check(str_contains($team, 'It too goes live once those checks pass (Jason, 2026-11-28)'), 'Tier 2 goes live on passing checks');
$check(substr_count($team, 'data_reason') === 2, 'Tier 1 and Tier 2 name the data_reason exception');
$check(str_contains($team, 'approving the daily batch (only data changes that take content off the site wait for it)'), 'Always-the-Founder\'s line scoped');
$check(str_contains($ctrl, "' in it not live yet'"), 'batch head states fact only');
$check(str_contains($ctrl, 'A release goes live once its checks pass; only a data change that takes content off the site (a data_reason migration) or a high-risk Tier 4 review waits for you.'), 'batch note states ruling 1');
// words only: no new PHP functions, no logic tokens changed in the edited function's signature
$check(substr_count($ctrl, 'function tv_cb_wq_batch(PDO $pdo, array $active): string') === 1, 'tv_cb_wq_batch signature unchanged');
$check(substr_count($team, 'function ') === 1, 'team-console.php still one function');

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
```

## `release.json`

```json
{
  "draft": true,
  "name": "ruling1-team-control-words",
  "title": "Team and Control pages: a release goes live once its checks pass (decisions/0179, 2026-11-28)",
  "kind": "wording",
  "tier": 1,
  "decision": "decisions/0179 — Note (Jason, 2026-11-28): rollout on passing checks; amends rule 1",
  "what": "Rewords the Team page's Tier 1, Tier 2 and 'Always the Founder's' lines, and the Work queue's batch head, Approve-the-batch title and note, so they say a release goes live once its checks pass and only a high-risk Tier 4 review or a data_reason change waits for the Founder.",
  "why": "The pages still said every release waits for the daily batch, which ruling 1 ended.",
  "files": [
    "app/admin/team-console.php",
    "app/admin/control-console.php"
  ],
  "tests": [
    "tools/ruling1-words/ruling1_words_test.php"
  ],
  "migrations": [],
  "data_reason": null,
  "checks_on_staging": "php -l on both files; ruling1_words_test.php; open /admin/config/team and the Work queue on /admin/config/control at 1280 and 390",
  "way_back": "Roll back on Releases (words only, no data touched)"
}
```

The session still needs to verify, test and zip-check this draft. None of it has been run.