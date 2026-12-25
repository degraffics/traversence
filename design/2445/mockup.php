<?php
// #2445, design gate mockup: the real support ticket page (app/admin/support-ticket-console.php) with the proposed words and controls, SAMPLE DATA ONLY.
// Works on its own copy of the app: it changes that copy's page, engine labels and pause file. Never point it at the live mirror.
//   MYSQL_TEST_DSN="mysql:host=127.0.0.1;dbname=t_design2445" MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv php mockup.php <COPY of the site>/app <out dir>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/'); $dsn = getenv('MYSQL_TEST_DSN') ?: '';
if (!is_file($app . '/admin/support-ticket-console.php') || $out === '' || strpos($dsn, 't_design2445') === false) { fwrite(STDERR, "usage: MYSQL_TEST_DSN=…dbname=t_design2445 php mockup.php <copy>/app <out dir>\n"); exit(2); }
if (strpos((string) realpath($app), 'traverse-3way-sync') !== false) { fwrite(STDERR, "that is the live mirror: give a copy\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require __DIR__ . '/words.php'; require __DIR__ . '/words-first.php';

// who is looking: 'staff' (no authority over the brief) or 'founder' (Jason on his own login): the real Access, given a sample staff row instead of a session
function mk_as(string $level): void
{
    foreach (['loaded' => true, 'staff' => ['status' => 'active', 'level' => $level, 'department' => 'svc', 'email' => '', 'role' => $level]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); }
}

/** The CEO's briefs to Jason still unfinished on these tasks (stands in for the plan's founderWait). */
function mk_briefs(array $tasks): array { return array_map(fn ($k) => ['id' => (int) $k['id'], 'task' => (string) $k['task'], 'q' => (string) $k['next_step']], array_values(array_filter($tasks, fn ($k) => (string) $k['status'] === 'No-go' && (string) $k['agent'] === 'CEO' && preg_match('/^Question to (Jason|the Founder)\b/', (string) $k['next_step'])))); }
/** What the page needs to know, or null: the briefs or the Tier V question he hasn't answered, the state ('wait' Pending, 'open' any other open status, 'closed'), whether the ticket has the turn, the tasks it works first, and his ruling since the close ($GLOBALS['mk'], set by each sample below; 'first': the first release). */
function mk_ctx(PDO $pdo, array $t, array $tasks): ?array
{
    $m = $GLOBALS['mk'] ?? []; $b = mk_briefs($tasks); $q = (string) ($m['q'] ?? ''); $st = (string) $t['status'];
    foreach ($m['had'] ?? [] as $id => $was) { $b[] = ['id' => $id, 'task' => '', 'q' => $was, 'had' => true]; }   // answered, its task not started
    usort($b, fn ($x, $y) => $x['id'] <=> $y['id']);
    if ((int) $t['tier'] === 5 && $q !== '') $b = [];   // a Tier V question keeps its own words, with or without a task of its own
    if (!$b && $q === '') return null;
    $is = array_column($b, 'id'); $w = array_values(array_filter($tasks, fn ($k) => in_array((string) $k['status'], ['Queued', 'Running'], true) && !in_array((int) $k['id'], $is, true)));
    return ['b' => $b, 'q' => $q, 'by' => (string) ($m['by'] ?? ''), 'turn' => SupportRun::paused((int) $t['id'], $pdo) === '', 'jason' => Access::isFounder(), 'answered' => (string) ($m['answered'] ?? ''), 'first' => !empty($m['first']),
        'state' => $st === 'Closed' ? 'closed' : ($st === 'Pending' && (string) $t['pending_kind'] === 'founder' ? 'wait' : 'open'), 'closed' => $st === 'Closed', 'work' => array_map(fn ($k) => (int) $k['id'], $w), 'running' => in_array('Running', array_column($w, 'status'), true),
        'close' => gmdate('Y-m-d H:i:s', (int) strtotime((string) $t['status_at'] . ' UTC') + SupportQueue::CLOSE_AFTER * 60), 'link' => fw_link((int) $t['id'])];
}
/** Why Run and Withdraw are greyed on a task, for this reader: [run, withdraw, the words in its fold]. Empty: live's own button. */
function mk_task_off(PDO $pdo, array $t, array $k): array
{
    if (!empty(($GLOBALS['mk'] ?? [])['first'])) return ['', '', ''];   // the second release's rules
    if ((string) $t['status'] === 'Closed') return [FW_CLOSED_WHY, FW_CLOSED_WHY, FW_CLOSED_FOLD];
    $j = Access::isFounder();
    if ((int) $t['tier'] === 5 && strpos((string) $k['task'], 'Answer the escalation') === 0) return [$j ? '' : FW_ANSWERED_RUN, FW_TIER5_WD, FW_TIER5_WD . ($j ? '' : ' ' . FW_ANSWERED_RUN)];
    if ($j) return ['', '', ''];
    if (mk_briefs([$k])) return array_fill(0, 3, fw_run_why());
    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND undo_data LIKE ? AND undo_data NOT LIKE '%\"undone\"%'"); $q->execute([(int) $t['id'], '%"mark":"own","task":' . (int) $k['id'] . '}%']);
    return $q->fetchColumn() ? [FW_ANSWERED_RUN, FW_ANSWERED_WD, FW_ANSWERED_WD] : ['', '', ''];
}
/** Our own addresses in a line are links, whole and pressable. */
function mk_links(string $html): string { return (string) preg_replace('~https://traversence\.com/[^\s<"]*[^\s<".,;:)]~', '<a href="$0">$0</a>', $html); }
function mk_say(string $words, array $c, callable $e): string { return mk_links(str_replace('{link}', $c['link'], $e($words))); }

/** The box above the request while he hasn't answered, in any status, and the Closed ticket's: one id, so a link to it always lands. */
function mk_box(array $t, string $wait, ?array $c, callable $e, callable $time): string
{
    if (!$c) return $wait !== '' ? '<p class="st-waitl" id="st-wait">' . $e($wait) . '</p>' : '';
    if ($c['first'] && $c['state'] !== 'wait') { $had = array_values(array_filter($c['b'], fn ($x) => !empty($x['had']))); if ($had) $wait = fw1_escalated($had[0]['id'], true, $c['turn']); return $wait !== '' ? '<p class="st-waitl" id="st-wait">' . $e($wait) . '</p>' : ''; }   // the first release: only while Pending
    $j = $c['jason']; $p = fn (string $w, string $a = '') => $w === '' ? '' : '<p' . $a . '>' . mk_say($w, $c, $e) . '</p>'; $when = fn (string $h, string $at) => str_replace('{date}', $time($at), $h);
    $rule = fn (bool $fill) => '<button class="st-b' . ($fill ? ' fill' : '') . '" type="button" data-st="ruling">Record ruling</button>'; $re = fn (bool $fill) => '<button class="st-b' . ($fill ? ' fill' : '') . '" type="button" data-st="reopen">Reopen</button>';
    if ($c['first']) return '<div class="st-waitl" id="st-wait">' . implode('', array_map(fn ($x) => $p($x[1], $x[0] === '' ? '' : ' class="' . $x[0] . '"' . ($x[0] === 'sm' ? ' id="st-swhy"' : '')), fw1_box($c['b'], $c['q'], $j, $c['turn']))) . ($j ? '<div class="row">' . $rule(true) . '</div>' : '') . '</div>';
    if ($c['closed']) {
        $l = $c['answered'] !== '' ? close7_answered($c['b'], '{date}', $j, [], $c['turn']) : close7_box($c['b'], $c['q'], $j);
        $h = ''; foreach ($l as $i => $x) $h .= $when($p($x, $i ? '' : ' class="hd"'), $c['answered']);
        return '<div class="st-waitl" id="st-wait" data-closed>' . $h . '<div class="row">' . ($c['answered'] !== '' ? $re(true) . ($j ? $rule(false) : '') : ($j ? $rule(true) . $re(false) : $re(false) . $rule(false))) . '</div></div>';
    }
    $open = $c['state'] === 'open'; $asks = $j ? implode('', array_map(fn ($x) => $p($x, ' class="q"'), fw_box_asks($c['b']))) : '';
    $h = $open ? $p(fw_open_head($c['b'], $c['q'], $j), ' class="hd"') . $asks . $p(fw_open_work($c['work'], $c['running'], $c['turn'], $j), ' id="st-work"') : $p($wait, ' class="hd"') . $asks;
    $h .= $p($j ? fw_box_jason($c['b'], $c['turn'], $open) : ($open ? fw_open_staff($c['b']) : fw_box_staff($c['b'])), ' id="st-way"');
    if ($j) $h .= '<div class="row">' . $rule(true) . '</div>';
    else $h .= '<div class="row"><button class="st-b' . ($open ? '' : ' fill') . '" type="button" data-st="askpm" aria-expanded="false" aria-controls="st-ask">Ask the Project Manager</button></div>'
        . '<div class="st-rf" id="st-ask" hidden role="group" aria-label="Ask the Project Manager"><label for="ask-text">What do you need?</label><textarea id="ask-text" rows="3" maxlength="300" data-spell></textarea><p class="st-ynote" id="ask-note">' . $e(fw_ask_note($c['b'], $c['turn'])) . ' <span>' . $e(close7_restart()) . '</span></p><p class="ak-note" data-st-ask hidden></p><div class="row"><button class="st-b fill" type="button" data-st="askapply">Add the task</button><button class="st-b" type="button" data-st="askcancel">Cancel</button></div></div>';
    if (!$open) $h .= $p(fw_status_why($j), ' class="sm" id="st-swhy"') . $when($p(close7_wait($j, '{date}'), ' class="sm" id="st-close7"'), $c['close']);
    return '<div class="st-waitl" id="st-wait"' . ($open ? ' data-open' : '') . '>' . $h . '</div>';
}

/** Record ruling for this wait: live's own form, changed. On Jason's login it opens as his answer (the question, one box, one button); what the system knows is not asked. */
function mk_form(string $live, ?array $c, callable $e): string
{
    if (!$c) return $live;
    $j = $c['jason']; $b = $c['b']; $n = fn (string $v) => mk_say($c['first'] && $v === 'own' ? fw1_note($b, $c['turn'], $c['state'] === 'wait') : ($c['closed'] ? close7_form_note($v, $b, $c['answered'] !== '') : fw_form_note($v, $b, $c['turn'])), $c, $e); $many = count($b) > 1;
    $sub = function (array $s) use (&$live) { foreach ($s as [$was, $now]) { if (substr_count($live, $was) !== 1) { fwrite(STDERR, "the form has changed: $was\n"); exit(1); } $live = str_replace($was, $now, $live); } };
    if (!$j) { $sub([['<label for="rl-text">', '<p class="st-ynote" id="rl-note">' . $n('relay') . '</p><label for="rl-text">']]); return $live; }
    $ask = $many ? '<fieldset class="own" id="rl-pick"><legend>Which brief are you answering?</legend><p class="ak-note" id="rl-pickno" role="alert" hidden></p>' . implode('', array_map(fn ($x) => '<label class="pk"><input type="radio" name="rl-brief" value="' . $x['id'] . '"><span>Task #' . $x['id'] . ', the CEO asks: ' . $e(fw_in(fw_quote($x['q']))) . ($c['first'] && fw1_had($x) !== '' ? '<br><small>' . $e(fw1_had($x)) . '</small>' : '') . '</span></label>', $b)) . '</fieldset>'
        : '<p class="own rq">' . $e($b ? ($c['first'] ? 'Task #' . $b[0]['id'] . ', the CEO asks: ' . fw_in(fw_quote($b[0]['q'])) : fw_box_asks($b)[0]) : 'The question, as ' . $c['by'] . ' escalated it: ' . fw_in(fw_quote($c['q']))) . '</p>' . ($c['first'] && $b && fw1_had($b[0]) !== '' ? '<p class="st-ynote own">' . $e(fw1_had($b[0])) . '</p>' : '');
    $sub([['<label for="rl-text">Their words, quoted exactly</label>', $ask . '<p class="st-ynote other" id="rl-onote" hidden>' . $n('own_other') . '</p><label for="rl-text" id="rl-textl">Your answer, in your own words</label>'],
        ['<label for="rl-by">', '<div class="other" hidden><label for="rl-by">'], ['placeholder="Jason (the Founder)"', 'placeholder="Their name or role"'],
        ['<p class="ak-note" data-st-rl hidden>', '</div><p class="st-ynote own" id="rl-note">' . $n('own') . '</p><p class="ak-note" data-st-rl hidden>'],
        ['data-st="rlapply">Record ruling</button>', 'data-st="rlapply">Record my answer</button>'],
        ['data-st="rlcancel">Cancel</button></div>', 'data-st="rlcancel">Cancel</button></div><button class="lk" type="button" data-st="rlwhose">Record someone else\'s words</button>']]);
    return $live;
}
/** The page's script for it, inside the page's own closure (its ask(), act(), pane()). */
function mk_js(?array $c): string
{
    return 'var MW=' . json_encode($c ? ['j' => $c['jason'], 'why' => fw_form_why($c['b']), 'pick' => count($c['b']) > 1, 'none' => FW_REFUSED['no brief chosen']] : null) . ';' . <<<'JS'
var rlf=$("#st-rl"),own=!!(MW&&MW.j);
function rlwho(o){own=o;$$("#st-rl .own").forEach(function(x){x.hidden=!o});$$("#st-rl .other").forEach(function(x){x.hidden=o});$("#rl-textl").textContent=o?"Your answer, in your own words":"Their words, quoted exactly";$("[data-st=rlapply]").textContent=o?"Record my answer":"Record their words";$("[data-st=rlwhose]").textContent=o?"Record someone else's words":"This is my own answer";["#rl-by","#rl-at","#rl-cite","#rl-why"].forEach(function(s){$(s).value=""});}
if(own){$("[data-st=rlwhose]").addEventListener("click",function(){rlwho(!own);$("#rl-text").focus();});
rlf.addEventListener("click",function(ev){if(!ev.target.closest("[data-st=rlapply]")||!own)return;
if(MW.pick&&!$("[name=rl-brief]:checked")){var n=$("#rl-pickno");n.textContent=MW.none;n.hidden=false;$("[name=rl-brief]").focus();ev.stopPropagation();return;}
var d=new Date(),z=function(x){return(x<10?"0":"")+x},k=$("[name=rl-brief]:checked");$("#rl-by").value="Jason (the Founder)";$("#rl-at").value=d.getFullYear()+"-"+z(d.getMonth()+1)+"-"+z(d.getDate())+"T"+z(d.getHours())+":"+z(d.getMinutes());$("#rl-why").value=k?MW.why.replace(/#\d+/,"#"+k.value):MW.why;},true);}
$$("[data-st=reopen]").forEach(function(b){b.addEventListener("click",function(){ask("Why reopen it? (kept on the thread)","Reopen",b).then(function(v){if(v===null||v===undefined)return;act(b,{act:"move",event:"reopen_same",reason:v},"Reopened.");});});});
var apm=$("[data-st=askpm]");if(apm){var apx=function(o){pane("#st-ask",o);apm.setAttribute("aria-expanded",o);if(!o)$("#ask-text").value="";};apm.addEventListener("click",function(){apx($("#st-ask").hidden);});$("[data-st=askcancel]").addEventListener("click",function(){apx(false);apm.focus();});$("#ask-text").addEventListener("keydown",function(ev){if(ev.key==="Escape"){ev.stopPropagation();apx(false);apm.focus();}});
$("[data-st=askapply]").addEventListener("click",function(){var v=$("#ask-text").value.trim(),n=$("[data-st-ask]");if(!v){n.textContent="Say what you need.";n.hidden=false;return;}act(this,{act:"task_add",to:"pm",task:v},"Added as a task for the Project Manager.");});}
JS;
}

$patch = function (string $f, array $subs) use ($app) {
    $src = (string) file_get_contents($app . $f);
    foreach ($subs as [$was, $now]) { if (substr_count($src, $was) !== 1) { fwrite(STDERR, "$f: the live code has changed (or this copy is used already): $was\n"); exit(1); } $src = str_replace($was, $now, $src); }
    file_put_contents($app . $f, $src);
};
$patch('/lib/SupportQueue.php', [
    ["'date' => 'Scheduled date'];\n    public const TASK_STATUSES", "'date' => 'Scheduled date', 'founder' => 'Requester reply (Jason)'];\n    public const TASK_STATUSES"],
    ["'Escalated'  => ['higher_tier_acted' => '=resume',", "'Escalated'  => ['higher_tier_acted' => '=resume', 'pend' => 'Pending',"],
    // Reopen says the reason the person wrote, only on a ticket closed with no ruling from Jason; every other ticket keeps live's words
    ["\$line = self::EVENT_WORDS[\$event] . (", "\$line = (\$event === 'reopen_same' && strpos((string) \$r['closed_reason'], 'Jason recorded no ruling') === 0 ? 'Reopened' : self::EVENT_WORDS[\$event]) . ("],
    ["'reopen_same' => ['Diagnosing: the same problem again', []]", "'reopen_same' => [strpos((string) (\$t['closed_reason'] ?? ''), 'Jason recorded no ruling') === 0 ? 'Diagnosing: reopen it' : 'Diagnosing: the same problem again', []]"],
]);
$src = (string) file_get_contents($app . '/admin/support-ticket-console.php');   // Record ruling's whole form goes through mk_form()
$f0 = strpos($src, "        . '<div class=\"st-rf st-rl\" id=\"st-rl\""); $f1 = strpos($src, "data-st=\"rlcancel\">Cancel</button></div></div>'"); if ($f0 === false || $f1 === false) { fwrite(STDERR, "Record ruling's form has changed\n"); exit(1); } $f1 += strlen("data-st=\"rlcancel\">Cancel</button></div></div>'");
file_put_contents($app . '/admin/support-ticket-console.php', substr($src, 0, $f0) . '        . mk_form(' . substr($src, $f0 + 10, $f1 - $f0 - 10) . ', $fw, $e)' . substr($src, $f1));
$patch('/admin/support-ticket-console.php', [
    // the status in full: the phone's chip wraps, the control is wide enough
    [".st-mh .chip{max-width:9rem;overflow:hidden;text-overflow:ellipsis}", ".st-mh .chip{max-width:9.5rem;white-space:normal;text-align:center;border-radius:.7rem;line-height:1.25;padding:.15rem .55rem}"],
    ["padding:.3rem .5rem;max-width:16rem;min-height:34px}", "padding:.3rem .5rem;max-width:16rem;min-height:34px}.st-dd select[disabled]{max-width:21rem;opacity:.6;cursor:not-allowed}.st-waitl>p{margin:.3rem 0;overflow-wrap:anywhere}.st-waitl .hd{font-weight:600}.st-waitl .sm{font-size:.82rem}.st-waitl .row{display:flex;gap:.5rem;margin:.5rem 0;flex-wrap:wrap}.st-waitl .st-rf{border:1px solid var(--st-edge);border-radius:.4rem;margin:.4rem 0}'\n        . '.st-ynote{margin:.4rem 0 0;font-size:.8rem;color:var(--st-meta);overflow-wrap:anywhere}.st-rl .st-ynote{margin:.4rem 0;font-size:.86rem;color:var(--st-ink)}.st-rl .rq{margin:0 0 .4rem;font-weight:600}.st-rl fieldset{border:0;padding:0;margin:0 0 .4rem}.st-rl legend{font-weight:600;padding:0;margin-bottom:.3rem}.st-rl .pk{display:flex;gap:.6rem;align-items:flex-start;border:1px solid #8D7E68;border-radius:.4rem;padding:.6rem;margin:0 0 .4rem;font-size:.9rem;color:var(--st-ink);cursor:pointer}.st-rl .pk input{width:auto;min-height:0;margin:.2rem 0 0;flex:none}'\n        . '.st :is(.st-waitl,.st-rl,#st-thread) a{color:inherit;overflow-wrap:anywhere;word-break:break-word}.st .lk{background:none;border:0;padding:.7rem 0 .3rem;font:inherit;font-size:.82rem;color:var(--st-ink);text-decoration:underline;cursor:pointer}.st [hidden]{display:none!important}.st .run-m{display:none}.st-rl #rl-pickno{margin:0 0 .4rem;color:var(--st-red);font-weight:600}"],
    ["'@media (max-width:767px){.st-waitl{order:1;margin:0 3px}}'", "'@media (max-width:767px){.st-waitl{order:1;margin:0 3px}.st .run-m{display:inline-flex}.st-waitl .st-b{min-height:44px}.r:has(#st-rl:not([hidden])) #st-wait:not([data-closed]) :is(.q,.row){display:none}}.st-waitl:has(#st-ask:not([hidden])) [data-st=askpm]{display:none}'"],
    // the Status control and the phone's Change status, greyed with their reason (the box says it in words)
    ["<select id=\"st-status\" data-st=\"status\"' . (\$moves ? '' : \$off('No status change is open from ' . \$stat))", "<select id=\"st-status\" data-st=\"status\"' . (\$moves ? '' : \$off(\$noMove))"],
    ["data-st=\"mvopen\"' . (\$moves ? '' : \$off('No status change is open from ' . \$stat))", "data-st=\"mvopen\"' . (\$moves ? '' : \$off(\$noMove))"],
    ["<div class=\"st-mtop\"><button class=\"st-b fill\"", "<div class=\"st-mtop\"><button class=\"st-b' . (\$fw ? '' : ' fill') . '\""],
    ["    \$moves = SupportQueue::moves(\$t);\n", "    \$moves = SupportQueue::moves(\$t); \$fw = mk_ctx(\$pdo, \$t, \$tasks); \$fwOn = \$fw && \$fw['state'] === 'wait'; if (\$fwOn) \$moves = [];\n    \$noMove = \$fwOn ? fw_status_why(\$fw['jason']) : 'No status change is open from ' . \$stat;\n"],
    ["(\$wait !== '' ? '<p class=\"st-waitl\" id=\"st-wait\">' . \$e(\$wait) . '</p>' : '')", "mk_box(\$t, \$wait, \$fw, \$e, \$time)"],
    // no move to choose from, so no "(now)": the control fits beside Priority at 1280; Details says what it waits on once
    ["'<option value=\"\">' . \$e(\$stat) . ' (now)</option>'", "'<option value=\"\">' . \$e(\$stat) . (\$fwOn ? '' : ' (now)') . '</option>'"],
    ["((string) \$t['pending_detail'] !== '' ? '<br><small>'", "((string) \$t['pending_detail'] !== '' && !\$fwOn ? '<br><small>'"],
    // Pending's kinds a person can choose: never this one
    ["array_keys(SupportQueue::PENDING), SupportQueue::PENDING)) . '</select></div>'", "array_keys(array_diff_key(SupportQueue::PENDING, ['founder' => 1])), array_diff_key(SupportQueue::PENDING, ['founder' => 1]))) . '</select></div>'"],
    // Run and Withdraw on the brief: greyed with their reason; on the phone, where the Agent column is hidden, Run is in the task's fold
    ["\$run = (string) \$k['status'] === 'No-go' ? '<button class=\"st-b\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\" title=\"Run this task again\"", "[\$noRun, \$noWd, \$offW] = mk_task_off(\$pdo, \$t, \$k); \$runB = fn (string \$c, string \$s = '') => '<button class=\"st-b' . \$c . '\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\"' . (\$noRun !== '' ? \$off(\$noRun) : ' title=\"Run this task again\"') . \$s . '>Run</button>';\n        \$run = (string) \$k['status'] === 'No-go' ? \$runB('', ' style=\"padding:.1rem .6rem;min-height:26px\"') : ''; \$was = (string) \$k['status'] === 'No-go' ? '<button class=\"st-b\" type=\"button\" data-st=\"trun\" data-tid=\"' . (int) \$k['id'] . '\" title=\"Run this task again\""],
    ["'<div class=\"row\"><button class=\"st-b\" type=\"button\" data-st=\"twd\" data-tid=\"' . (int) \$k['id'] . '\" title=\"Withdraw this task: it is no longer needed (Undo is on its thread line)\">Withdraw task</button></div>' : '')", "'<div class=\"row\">' . ((string) \$k['status'] === 'No-go' && empty(\$GLOBALS['mk']['first']) ? \$runB(' run-m') : '') . '<button class=\"st-b\" type=\"button\" data-st=\"twd\" data-tid=\"' . (int) \$k['id'] . '\"' . (\$noWd !== '' ? \$off(\$noWd) : ' title=\"Withdraw this task: it is no longer needed (Undo is on its thread line)\"') . '>Withdraw task</button></div>' . (\$offW !== '' ? '<p class=\"st-ynote\">' . \$e(\$offW) . '</p>' : '') : '')"],
    // Add a task, while it waits: what happens next
    ["<input id=\"tf-task\" autocomplete=\"off\" data-spell>", "<input id=\"tf-task\" autocomplete=\"off\" data-spell>' . (\$fw && !\$fw['closed'] && (!\$fw['first'] || \$fw['state'] === 'wait') ? '<p class=\"st-ynote\" id=\"tf-note\">' . \$e(fw_add_note(\$fw['turn'])) . (\$fw['first'] ? '' : ' <span>' . \$e(close7_restart()) . '</span>') . '</p>' : '') . '"],
    // a thread line: our own links work; Undo on Jason's own ruling is his alone, on a brief's withdrawal the three's, and says what it does
    ["nl2br(\$e(\$text))) . \$ub", "mk_links(nl2br(\$e(\$text)))) . \$ub"],
    ["((\$un['field'] ?? '') === 'tier' && \$tierWhy !== '' ? \$off(\$tierWhy) : ' title=\"Undo this: the old value comes back, and the Undo is its own line\"') . '>Undo</button>';", "((\$no = (\$un['field'] ?? '') === 'tier' ? \$tierWhy : (!empty(\$GLOBALS['mk']['first']) ? ((\$un['mark'] ?? '') === 'own' ? fw1_undo_why(Access::isFounder(), !empty(\$un['task'])) : '') : (Access::isFounder() ? '' : ((\$un['mark'] ?? '') === 'own' ? FW_UNDO_OWN_WHY : (!empty(\$un['brief']) ? fw_undo_wd_why() : ''))))) !== '' ? \$off(\$no) : ((\$un['mark'] ?? '') === 'own' && empty(\$GLOBALS['mk']['first']) ? ' data-uq=\"' . \$e(FW_UNDO_ASK . ((string) \$t['status'] === 'Closed' ? close7_undo() : '')) . '\" title=\"Undo this: the question waits for you again\"' : ' title=\"Undo this: the old value comes back, and the Undo is its own line\"')) . '>Undo</button>' . (\$no !== '' && \$no !== \$tierWhy ? '<span class=\"st-ynote\"> ' . \$e(\$no) . '</span>' : '');"],
    ["ask(\"Why undo it? (kept on the thread)\",\"Undo\",b)", "ask(b.getAttribute(\"data-uq\")||\"Why undo it? (kept on the thread)\",\"Undo\",b)"],
    ["'function pad(x){", "mk_js(\$fw)\n        . 'function pad(x){"],
]);

require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php'; require_once $app . '/lib/FounderMail.php'; require_once $app . '/lib/Notify.php';
require_once $app . '/admin/Access.php'; mk_as('staff');
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'tv', getenv('MYSQL_TEST_PASS') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $R = 'SupportRun'; $S::reset(); $S::$follow = false; $R::$staging = false;   // each step below is made on purpose, nothing follows by itself
$R::$sender = fn (string $ev, array $p) => '';                                                // nothing is sent anywhere
$js = realpath(dirname($app) . '/website/js');
$shell = fn (string $b) => '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>.tv-ask-lb{--tv-canvas:#E4DCC5;--tv-hold:#8f5600;--tv-field:#F6F1E4;--tv-card-a:#F6F1E4;--tv-card-b:#F6F1E4;--tv-ink:#2A1D14;--tv-meta:color-mix(in srgb,#2A1D14 35%,#7A6A52);--tv-line-strong:color-mix(in srgb,#3E2B1F 58%,#E4DCC5);--tv-crimson:#8C3A23;--tv-moss:#6B7F62}body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:60px 16px 90px}@media(max-width:767px){.wrap{padding:60px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script><script src="file://' . $js . '/tv-ask.js"></script></head><body><div class="wrap">' . $b . '</div></body></html>';
$pf = $app . '/data/support-paused.json'; $file = json_decode((string) file_get_contents($pf), true);
file_put_contents($pf, json_encode(['allow' => [5]] + $file));

// ticket 5's shape: Critical, Tier IV, Evaluating, 14 tasks: 12 Done, 1 Withdrawn, and #452, the CEO's brief to Jason, No-go
$mk = function (int $id, string $no, string $subject, string $request, int $pri, int $tier) use ($pdo, $S) {
    $was = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => $subject, 'request' => $request, 'sent_by' => 'Sample staff', 'priority' => $pri, 'tier' => $tier], 'Sample staff');
    $pdo->prepare('UPDATE support_tickets SET id = ?, ticket_no = ? WHERE id = ?')->execute([$id, $no, $was]); $pdo->exec("UPDATE support_thread SET ticket_id = $id WHERE ticket_id = $was"); return $id;
};
$t5 = $mk(5, 'TRV-20261218-00005', 'Sample: write the support queue\'s playbooks', "Write a playbook for each of the nine categories.\nDone when: the draft covers all nine categories\nJason has approved the draft", 1, 4);
$mk(6, 'TRV-20260105-00002', 'Sample: the next ticket in the queue\'s order', "Sample.\nDone when: the sample item shows", 1, 3);
$S::apply($pdo, 5, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $S::apply($pdo, 5, 'cause_found', ['reason' => 'the nine categories have no playbook'], 'Support agent');
$ins = $pdo->prepare('INSERT INTO support_tasks (id, ticket_id, at, task, action, agent, status, evidence, done_at, next_step) VALUES (?, 5, ?, ?, ?, ?, ?, ?, ?, ?)');
$names = ['Read what is already set', 'List the nine categories', 'Draft Issue in full', 'Draft Request', 'Draft Question', 'Draft Correction', 'Draft Account', 'Draft Billing', 'Draft Report', 'Draft Decision', 'Draft Alert', 'Check the draft'];
foreach ($names as $i => $n) $ins->execute([400 + $i, gmdate('Y-m-d H:i:s', strtotime('2026-12-18 17:00 UTC') + $i * 5400), 'Sample: ' . $n, 'task', $i % 3 ? 'Support agent' : 'Project Manager', 'Done', 'Sample evidence.', gmdate('Y-m-d H:i:s', strtotime('2026-12-18 18:00 UTC') + $i * 5400), '']);
$ins->execute([430, '2026-12-20 17:00:00', 'Sample: Draft a tenth category', 'task', 'Support agent', 'Withdrawn', '', '2026-12-20 18:00:00', 'Withdrawn: there are nine categories']);
$q = 'Decision (nothing changes on the site yet): approve the playbooks draft as the Done-when asks? Read claude-docs/support-queue-playbooks.md (all nine categories, Issue in full). Yes closes the ticket; or name what to change.';
$ins->execute([452, '2026-12-25 14:20:00', 'Decision Brief to Jason: approve the playbooks draft', 'decide', 'CEO', 'No-go', '', null, 'Question to Jason: ' . $q]);
$b1 = ['id' => 452, 'task' => 'Decision Brief to Jason: approve the playbooks draft', 'q' => 'Question to Jason: ' . $q];
$q2 = 'Decision (nothing changes on the site yet): may the playbooks name the reply times to customers? Yes, or say what they may promise.';
$b2 = ['id' => 460, 'task' => 'Decision Brief to Jason: name the reply times', 'q' => 'Question to Jason: ' . $q2];
$qt = 'may a business post photos of its customers without asking each of them?';
$mk(7, 'TRV-20261221-00004', 'Sample: which photos a business may post', "Sample.\nDone when: the rule is on the page", 2, 4);
$pdo->exec("UPDATE support_tickets SET at = '2026-12-18 16:30:00', due_at = '2026-12-18 23:59:59'"); $pdo->exec("UPDATE support_thread SET at = '2026-12-18 16:45:00'");

$last = fn (): int => (int) $pdo->query('SELECT MAX(id) FROM support_thread')->fetchColumn(); $mark = $last();
$step = function (string $utc) use ($pdo, &$mark, $last) {   // the lines written since the last step happened at this moment; a status line dates the status too
    $pdo->prepare('UPDATE support_thread SET at = ? WHERE id > ?')->execute([$utc, $mark]); $pdo->prepare("UPDATE support_tickets SET status_at = ? WHERE id IN (SELECT ticket_id FROM support_thread WHERE id > ? AND kind = 'status')")->execute([$utc, $mark]); $mark = $last();
};
$save = function (string $name, string $as, array $m = [], int $id = 5) use ($pdo, $S, $out, $shell) { $GLOBALS['mk'] = $m; mk_as($as); file_put_contents("$out/$name.html", $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $id)))); mk_as('staff'); };
$snap = function () use ($pdo, &$mark) { $o = [$mark]; foreach (['support_tickets', 'support_tasks', 'support_thread', 'site_release_settings'] as $t) { try { $o[$t] = $pdo->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC); } catch (PDOException $x) { $o[$t] = []; } } return $o; };   // the settings table is made by the first turn passed
$back = function (array $o) use ($pdo, &$mark) { $mark = $o[0]; unset($o[0]); foreach ($o as $t => $rows) { if (!$rows && $t === 'site_release_settings' && !$pdo->query("SHOW TABLES LIKE '$t'")->fetch()) continue; $pdo->exec("DELETE FROM $t"); foreach ($rows as $r) $pdo->prepare("INSERT INTO $t (" . implode(',', array_map(fn ($c) => "`$c`", array_keys($r))) . ') VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')')->execute(array_values($r)); } };
$rule = function (string $who, string $body, string $m, int $task = 0, int $id = 5, string $via = 'page') use ($pdo, $S) { $l = $S::line($pdo, $id, 'action', $who, 'Applied (' . $via . ', ' . $who . '): ruling: ' . $body); $pdo->prepare('UPDATE support_thread SET undo_data = ? WHERE id = ?')->execute([json_encode(['type' => 'ruling', 'mark' => $m, 'task' => $task]), $l]); };
$over = function (string $words, int $id = 5) use ($pdo, $S) { $S::line($pdo, $id, 'status', 'the system', $words, 'Pending', 'Evaluating'); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating', pending_kind = '', pending_detail = '', resume_status = '' WHERE id = $id"); };   // apply() writes this from the event's words; the prefix is this kind's own
$close = function (array $b, int $id = 5) use ($pdo, $S) { $S::line($pdo, $id, 'status', 'the clock', $S::EVENT_WORDS['closed_no_reply'] . ': ' . close7_reason($b), 'Pending', 'Closed'); $pdo->exec("UPDATE support_tickets SET status = 'Closed', pending_kind = '', pending_detail = '' WHERE id = $id"); $pdo->prepare('UPDATE support_tickets SET closed_reason = ? WHERE id = ?')->execute([close7_reason($b), $id]); };
$turn = fn (int $id): bool => $R::paused($id, $pdo) === ''; $by = 'Jason (the Founder)'; $yes = 'Yes, I approve the draft. Name the reply times in Billing too.';

// 1. the brief stops with its question, the ticket goes Pending, its turn passes on (the live apply(), passTurn() and their lines)
$S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): question: task #452 stops: Question to Jason: ' . $q . ' No task is made: the answer is its Run, a change or its withdrawal.');
$step('2026-12-25 15:04:00'); $sPre = $snap();
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$b1]), 'reason' => fw_pend()], 'the system');
$step('2026-12-25 15:05:00');
$save('waiting', 'staff'); $save('waiting-jason', 'founder'); $wait = $S::waitingOn($pdo, $S::ticket($pdo, 5)); $s0 = $snap();
$turnLine = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = 5 AND body LIKE 'Its turn is over%'")->fetchColumn(); $pendLine = $pdo->query("SELECT body FROM support_thread WHERE ticket_id = 5 AND to_status = 'Pending'")->fetchColumn();

// 2. two briefs: he chooses which one he answers
$back($sPre); $ins->execute([460, '2026-12-25 14:25:00', $b2['task'], 'decide', 'CEO', 'No-go', '', null, $b2['q']]);
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$b1, $b2]), 'reason' => fw_pend([$b1, $b2])], 'the system'); $step('2026-12-25 15:05:00');
$save('two', 'staff'); $save('two-jason', 'founder');
//    … and answers one: its task is Queued with his words, the box stays for the other
$rule('Jason', fw_ruling('own', $by, '2026-12-26T16:00:00Z', $yes, fw_form_why([$b1]), 'Jason'), 'own', 452); $over(fw_over('ruling', 'Jason', [$b1], $turn(5), [$b2])); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 452");
$step('2026-12-26 16:00:30'); $save('two-one', 'staff'); $save('two-one-jason', 'founder'); $back($s0);

// 3. a relayed ruling: recorded, moves nothing
$rule('Sample staff', fw_ruling('relayed', $by, '2026-12-26T17:30:00Z', 'Yes, go ahead with the draft.', 'he said it on a call', 'Sample staff', fw_link(5)), 'relayed');
$step('2026-12-26 17:42:00'); $save('relayed', 'staff'); $back($s0);
//    he answered the CEO directly: the CEO records his words, withdraws the brief and goes on in the CEO's own name; nobody asks him again
$rule('CEO', fw_ruling('relayed', $by, '2026-12-26T18:00:00Z', 'The draft is fine by me.', 'he answered the CEO directly', 'the CEO'), 'relayed', 0, 5, 'agent');
$S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): task_withdraw: task #452 (' . $b1['task'] . '): he answered the CEO directly, see the line below; the CEO decides (was: No-go)');
$over(fw_over('withdrawn', 'the CEO', [$b1], $turn(5))); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: he answered the CEO directly' WHERE id = 452"); $step('2026-12-26 18:05:00'); $save('relayed-ceo', 'staff'); $back($s0);

// 4. staff ask the Project Manager: a real task, the ticket goes back into the order, then waits again
$words = 'The draft changed since the brief: Billing has new reply times. Can the brief be updated?';
$tn = $S::addTask($pdo, 5, 'Sample staff asks: ' . $words, 'task', 'Project Manager', 'Sample staff');
$pdo->exec("UPDATE support_tasks SET id = 453, at = '2026-12-26 18:10:00' WHERE id = $tn");
$S::line($pdo, 5, 'action', 'Sample staff', 'Applied (page, Sample staff): ' . fw_ask_line(453)); $over(fw_over('asked', 'Sample staff', [$b1], $turn(5), [], 453)); $step('2026-12-26 18:10:00');
$save('asked', 'staff'); $save('asked-jason', 'founder'); $back($s0);
// F. THE FIRST RELEASE, on its own. Ticket 5 as it is now: Escalated at Tier IV by the clock, tasks #452 and #503 both asking Jason; #503 is the code's own "Answer the escalation" task, whose title says "never sent to Jason"
$back($sPre); $f = ['first' => 1]; $pdo->exec("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Evaluating' WHERE id = 5");
$qs = [452 => 'Question to Jason: Decision (nothing changes on the site yet): approve the playbooks draft as the Done-when asks? Read claude-docs/support-queue-playbooks.md (all nine categories, Issue in full) and releases/support-queue-playbooks.json, both in main. Yes closes the ticket; or name what to change.',
    503 => 'Question to Jason (via the CEO, Decision Brief, Tier 5): Decision (nothing changes on the site yet): approve the playbooks draft (claude-docs/support-queue-playbooks.md, releases/support-queue-playbooks.json, both in main) as the Done-when asks? Yes closes the ticket; or name what to change.'];
$pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = 452')->execute([$qs[452]]);
$ins->execute([503, '2026-12-25 14:45:00', 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier IV: decided here, never sent to Jason), record the answer, and the work goes on.', 'decide', 'CEO', 'No-go', '', null, $qs[503]]);
$S::line($pdo, 5, 'action', 'CEO', 'Applied (agent, CEO): question: task #503 stops: ' . $qs[503] . ' No task is made: the answer is its Run, a change or its withdrawal.'); $step('2026-12-25 15:04:30'); $f1 = ['id' => 452, 'task' => '', 'q' => $qs[452]]; $f2 = ['id' => 503, 'task' => '', 'q' => $qs[503]]; $fPre = $snap(); $fover = function (string $w) use ($over, $pdo) { $over($w); $pdo->exec("UPDATE support_thread SET to_status = 'Escalated' WHERE to_status = 'Evaluating' AND from_status = 'Pending' AND ticket_id = 5"); $pdo->exec("UPDATE support_tickets SET status = 'Escalated', resume_status = 'Evaluating' WHERE id = 5"); };
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$f1, $f2]), 'reason' => fw_pend([$f1, $f2])], 'the system'); $step('2026-12-25 15:05:00');
$save('first-two', 'staff', $f); $save('first-two-jason', 'founder', $f); $s2 = $snap();
//    he answers #503: only it runs; Undo is greyed for everyone; he can answer it again until its task starts, or answer #452
$rule('Jason', fw_ruling('own', $by, '2026-12-26T16:00:00Z', 'Yes. Name the reply times in Billing too.', fw_form_why([$f2]), 'Jason'), 'own', 503); $step('2026-12-26 16:00:00'); $fover(fw_over('ruling', 'Jason', [$f2], $turn(5), [$f1])); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 503"); $step('2026-12-26 16:00:30');
$m = $f + ['had' => [503 => $qs[503]]]; $save('first-answered', 'staff', $m); $save('first-answered-jason', 'founder', $m);
$rule('Jason', fw_ruling('own', $by, '2026-12-26T16:20:00Z', 'Yes, but leave the reply times out.', fw_form_why([$f2]), 'Jason'), 'own', 503); $S::line($pdo, 5, 'action', 'the system', fw1_again(503, $turn(5))); $step('2026-12-26 16:20:00'); $save('first-again', 'founder', $m); $back($s2);
//    someone passes his words on; Jason records someone else's; the CEO relays his answer
$rule('Sample staff', fw_ruling('relayed', $by, '2026-12-26T17:30:00Z', 'Yes, go ahead with the draft.', 'he said it on a call', 'Sample staff', fw_link(5)), 'relayed'); $rule('Jason', fw_ruling('own_other', 'the CTO', '2026-12-26T17:35:00Z', 'The draft fits the queue.', 'for the record', 'Jason'), 'own_other'); $step('2026-12-26 17:42:00');
$rule('CEO', fw_ruling('relayed', $by, '2026-12-26T18:00:00Z', 'The draft is fine by me.', 'he answered the CEO directly', 'the CEO'), 'relayed', 0, 5, 'agent'); $step('2026-12-26 18:00:00'); $save('first-relayed', 'staff', $f); $back($fPre);
//    one brief: #452 withdrawn as the same question
$pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: the same question as task #503' WHERE id = 452");
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$f2]), 'reason' => fw_pend()], 'the system'); $step('2026-12-25 15:05:00'); $save('first-one', 'staff', $f); $save('first-one-jason', 'founder', $f); $firstWait = $S::waitingOn($pdo, $S::ticket($pdo, 5)); $back($s0);

// 5. the reminder's line, then his own ruling: the task is Queued again with his words, the ticket goes back into the order
$S::line($pdo, 5, 'action', 'the clock', fw_reminded([$b1], 2, FW_REMINDED), '', '', '', 1, '', '{"clock":"reminder"}'); $step('2026-12-27 15:10:00'); $s1 = $snap();
$rule('Jason', fw_ruling('own', $by, '2026-12-28T16:20:00Z', $yes, fw_form_why([$b1]), 'Jason'), 'own', 452); $step('2026-12-28 16:21:00');
$over(fw_over('ruling', 'Jason', [$b1], $turn(5))); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 452");
$step('2026-12-28 16:21:30'); $save('answered', 'staff'); $save('answered-jason', 'founder');
//    he takes it back before it runs: the brief's task has its question again, and the ticket waits
$u = (int) $pdo->query("SELECT id FROM support_thread WHERE undo_data LIKE '%\"mark\":\"own\"%' ORDER BY id DESC LIMIT 1")->fetchColumn(); $S::line($pdo, 5, 'action', 'Jason', 'Applied (page, Jason): undo: line #' . $u . ': ' . fw_undone([$b1], 'I want to read the Billing part again.'));
$pdo->exec("UPDATE support_thread SET undo_data = '{\"type\":\"ruling\",\"mark\":\"own\",\"task\":452,\"undone\":1}' WHERE id = $u"); $pdo->prepare("UPDATE support_tasks SET status = 'No-go', next_step = ? WHERE id = 452")->execute([$b1['q']]);
$S::apply($pdo, 5, 'pend', ['kind' => 'founder', 'detail' => fw_detail([$b1]), 'reason' => fw_pend()], 'the system'); $step('2026-12-28 17:00:00'); $save('undone', 'founder'); $back($s1);

// 6. seven days with no ruling: Closed with its note; then he rules; then it is reopened (the engine's own reopen, with the reason the person wrote)
$close([$b1]); $step('2027-01-01 15:10:00'); $save('closed', 'staff'); $save('closed-jason', 'founder');
$rule('Jason', fw_ruling('own', $by, '2027-01-02T17:05:00Z', $yes, fw_form_why([$b1]), 'Jason') . close7_ruling_end(), 'own', 452); $step('2027-01-02 17:05:00');
$m = ['answered' => '2027-01-02 17:05:00']; $save('closed-answered', 'staff', $m); $save('closed-answered-jason', 'founder', $m);
$S::apply($pdo, 5, 'reopen_same', ['reason' => 'Jason has answered, so the draft can go on.'], 'Sample staff'); $S::line($pdo, 5, 'action', 'the system', fw_reopened_ruling([$b1], $turn(5))); $pdo->exec("UPDATE support_tasks SET status = 'Queued', next_step = '' WHERE id = 452");
$step('2027-01-02 17:20:00'); $save('reopened', 'staff'); $back($sPre);

// 7. a Tier V question with no brief task: ticket 7, escalated by the Project Manager, its brief sent, then the same wait in its own words
$pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'date' WHERE id = 5"); file_put_contents($pf, json_encode(['allow' => [7]] + $file)); $m = ['q' => $qt, 'by' => 'the Project Manager'];
$S::apply($pdo, 7, 'picked_up', ['owner' => 'Project Manager'], 'the system'); $S::apply($pdo, 7, 'cause_found', ['reason' => 'no rule is set'], 'Support agent'); $step('2026-12-22 16:00:00');
$S::apply($pdo, 7, 'escalate', ['reason' => $qt], 'Project Manager'); $step('2026-12-22 17:00:00');
$pdo->prepare("INSERT INTO support_tasks (id, ticket_id, at, task, action, agent, status, evidence, done_at, next_step) VALUES (455, 7, '2026-12-22 17:01:00', ?, 'decide', 'CEO', 'Done', 'Sample: the Decision Brief was sent to Jason.', '2026-12-22 17:30:00', '')")->execute(['Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier V: a Founder ruling, sent to Jason as a Decision Brief)']);
//    the same question while its own "Answer the escalation" task is still the CEO's brief to him: nobody withdraws that task
$s7 = $snap(); $pdo->prepare("UPDATE support_tasks SET status = 'No-go', evidence = '', done_at = NULL, next_step = ? WHERE id = 455")->execute(['Question to Jason: ' . $qt]);
$S::apply($pdo, 7, 'pend', ['kind' => 'founder', 'detail' => fw_detail([], $qt), 'reason' => fw_pend()], 'the system'); $step('2026-12-22 17:31:00'); $save('tier5-task', 'staff', $m, 7); $save('tier5-task-jason', 'founder', $m, 7); $back($s7);
$S::apply($pdo, 7, 'pend', ['kind' => 'founder', 'detail' => fw_detail([], $qt), 'reason' => fw_pend()], 'the system'); $step('2026-12-22 17:31:00');
$save('first-tier5', 'staff', $m + ['first' => 1], 7); $save('first-tier5-jason', 'founder', $m + ['first' => 1], 7); $s7 = $snap();
$rule('Jason', fw_ruling('own', $by, '2026-12-23T16:00:00Z', 'Only with their written yes.', fw_form_why([]), 'Jason'), 'own', 0, 7); $step('2026-12-23 16:00:00'); $S::line($pdo, 7, 'status', 'the system', fw_over('ruling_q', 'Jason', [], $turn(7)), 'Pending', 'Evaluating'); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating', pending_kind = '', pending_detail = '', resume_status = '' WHERE id = 7"); $step('2026-12-23 16:00:30'); $save('first-tier5-answered', 'founder', ['first' => 1], 7); $back($s7);
$waitQ = $S::waitingOn($pdo, $S::ticket($pdo, 7)); $save('tier5', 'staff', $m, 7); $save('tier5-jason', 'founder', $m, 7);
$S::line($pdo, 7, 'action', 'the clock', fw_reminded([], 2, FW_REMINDED), '', '', '', 1, '', '{"clock":"reminder"}'); $step('2026-12-24 17:35:00');
$close([], 7); $step('2026-12-29 17:35:00'); $save('tier5-closed', 'staff', $m, 7); $save('tier5-closed-jason', 'founder', $m, 7);
$S::apply($pdo, 7, 'reopen_same', ['reason' => 'Two businesses asked about this again.'], 'Sample staff');
$tn = $S::addTask($pdo, 7, 'Decision Brief to Jason: ' . $qt, 'decide', 'CEO', 'the system'); $pdo->exec("UPDATE support_tasks SET id = 461, at = '2026-12-30 16:00:00' WHERE id = $tn");
$S::line($pdo, 7, 'action', 'the system', fw_reopened_q(461, false, $turn(7))); $step('2026-12-30 16:00:00'); $save('tier5-reopened', 'staff', $m, 7); $save('tier5-reopened-jason', 'founder', $m, 7);

// 8. the reminder as the site sends it: FounderMail::withButton's body, Notify::buttonOf's reading of it, and Notify::deliverEmail's own plain-text layout
$mail = function (string $name, array $m, int $id) use ($out) {
    [$title, $body, $close, $btn] = $m;
    [$mb, $label, $bl] = Notify::buttonOf(FounderMail::withButton($body . "\n\n" . $close, $btn, fw_link($id)));
    $text = $title . "\n\n" . $mb . "\n\n" . $label . ': ' . $bl . "\n\n-- \n" . 'You get this email because of your choices for "' . FW_REMIND_KIND . '". Change them: https://traversence.com/admin/dashboard/comms' . "\nTraversence";
    $h = preg_replace('~https://[^\s<]+~', '<a href="$0">$0</a>', htmlspecialchars($text, ENT_NOQUOTES));
    file_put_contents("$out/$name.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#fff;color:#202124;font:15px/1.5 system-ui,Arial,sans-serif}#mail{max-width:760px;margin:60px auto 0;padding:14px 18px 24px}h1{font-size:1.25rem;font-weight:500;margin:.2rem 0 .7rem;overflow-wrap:anywhere}.f{color:#5f6368;font-size:.85rem;border-bottom:1px solid #ddd;padding-bottom:.7rem;margin-bottom:.9rem}.t{white-space:pre-wrap;overflow-wrap:anywhere}a{color:#1a56c4}</style></head><body><div id="mail"><h1>' . htmlspecialchars($title) . ' · Traversence</h1><div class="f">From Traversence, to Jason</div><div class="t">' . $h . '</div></div></body></html>');
    return $text;
};
$zone = function (string $utc): string { $d = new DateTime($utc . ' UTC'); $d->setTimezone(new DateTimeZone('America/Phoenix')); return $d->format('M j, Y, g:i A T'); };   // an email can't draw the site's time element: written out, with its zone
$e1 = $mail('email', fw_mail('TRV-20261218-00005', fw_name($b1['task']), [$b1], '', 2, $zone('2027-01-01 15:05:00')), 5);
$e2 = $mail('email-tier5', fw_mail('TRV-20261221-00004', 'which photos a business may post', [], $qt, 2, $zone('2026-12-29 17:31:00'), 'the Project Manager'), 7);

// every state's words, for the README and the checks
$say = ['wait: ' . $wait, 'wait, two: ' . fw_detail([$b1, $b2]), 'wait, Tier V: ' . $waitQ, 'turn: ' . $turnLine, 'pend: ' . $pendLine];
foreach ([true, false] as $tn) { foreach (['ruling', 'ruling_q', 'run', 'withdrawn', 'asked', 'added'] as $h) $say[] = 'over, ' . $h . ($tn ? ', has the turn' : '') . ': ' . fw_over($h, ['withdrawn' => 'the CEO', 'run' => 'Jason'][$h] ?? 'Sample staff', [$b1], $tn, [], 453); }
$say[] = 'over, one of two: ' . fw_over('ruling', 'Jason', [$b1], false, [$b2]);
$say[] = 'own_other: ' . fw_ruling('own_other', 'the CEO', '2026-12-28T16:20:00Z', 'The draft is ready.', 'for the record.', 'Jason');
$b3 = ['id' => 470, 'task' => 'x', 'q' => 'x']; $say[] = 'three: ' . fw_detail([$b1, $b2, $b3]) . ' / ' . fw_form_note('own', [$b1, $b2, $b3], false);
$say[] = 'mail, two others: ' . explode("\n\n", fw_mail('{no}', 'x', [$b1], '', 2, '{date}', '', [$b2, $b3])[1])[3]; $say[] = 'closed, two answered: ' . implode(' / ', close7_answered([$b1, $b2], '{time}', false)); $say[] = 'reopened, two answered: ' . fw_reopened_ruling([$b1, $b2], false);
$say[] = 'relayed, closed: ' . fw_ruling('relayed', 'x', 'y', 'He said "yes".', 'z', 'Sample staff', '{link}', 'closed'); $say[] = 'relayed, closed and answered: ' . fw_ruling('relayed', 'x', 'y', 'w', 'z', 'Sample staff', '{link}', 'answered'); $say[] = 'form, relay, closed and answered: ' . close7_form_note('relay', [$b1], true);
$say[] = 'answered while a task is open: ' . fw_answered_open([$b1], false) . ' / ' . fw_answered_open([], false); $say[] = 'undone, already Done: ' . fw_undone([], 'why', [461], 470); $say[] = 'reopen, another ticket: ' . $S::moves(['status' => 'Closed', 'closed_reason' => 'x'])['reopen_same'][0];
$say[] = 'form, two: ' . fw_form_note('own', [$b1, $b2], false); $say[] = 'form, Tier V: ' . fw_form_note('own', [], false); $say[] = 'form, has the turn: ' . fw_form_note('own', [$b1], true);
$say[] = 'closed, two: ' . implode(' / ', close7_box([$b1, $b2], '', false)); $say[] = 'closed, one of two answered: ' . implode(' / ', close7_answered([$b1], '{time}', false, [$b2])); $say[] = 'closed, Tier V answered: ' . implode(' / ', close7_answered([], '{time}', false));
$say[] = 'reopened, Tier V, ruled: ' . fw_reopened_q(461, true, false); $say[] = 'reminded, Tier V: ' . fw_reminded([], 2, FW_REMINDED); $say[] = 'close, Tier V: ' . close7_reason([]);
$say[] = 'failed: ' . fw_reminded([$b1], 2, '', 'the mail server refused it.') . close7_reminder_failed();
$say[] = 'mail, another brief: ' . explode("\n\n", fw_mail('{no}', 'x', [$b1], '', 2, '{date}', '', [$b2])[1])[3];
foreach (['run' => 'Sample staff', 'withdrawn' => 'the CEO', 'added' => 'Sample staff'] as $h => $w) $say[] = "first, over, $h: " . fw_over($h, $w, [$f2], false, [], 504); $say[] = 'first, Escalated again after an added task: ' . fw1_escalated(504, false, false); $say[] = 'first, Undo once its task has started: ' . fw1_undo_why(true, true, true) . ' / ' . fw1_undo_why(false, true, true); $say[] = 'first, wait line: ' . $firstWait; $say[] = 'first, over, one of two, run: ' . fw_over('run', 'Sample staff', [$f2], false, [$f1]);
foreach (FW1_REFUSED as $k => $v) $say[] = "first, refused, $k: $v";
foreach (FW_REFUSED as $k => $v) $say[] = "refused, $k: $v";
echo implode("\n", $say) . "\n\n--- email\n$e1\n\n--- email, Tier V\n$e2\n";
file_put_contents($pf, json_encode($file));
if (strpos($turnLine, 'Its turn is over (Pending: Requester reply (Jason)') !== 0) { fwrite(STDERR, "FAIL: the turn's line\n"); exit(1); }
// 'live' words this release makes untrue, and round 1's, are in no page or email
foreach (glob("$out/*.html") as $f) foreach (['The same problem was reported again', 'o answer came from Jason', 'Kept on the ticket only', 'finished the CEO', 'task #0'] as $x) if (strpos((string) file_get_contents($f), $x) !== false) { fwrite(STDERR, 'FAIL: "' . $x . '" in ' . basename($f) . "\n"); exit(1); }
if (end($say) === false || strpos(implode('', $say), 'reopen, another ticket: Diagnosing: the same problem again') === false) { fwrite(STDERR, "FAIL: another ticket's Reopen changed\n"); exit(1); }
