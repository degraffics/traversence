<?php
// /api/support.php — the support queue's page actions (support queue step 5, r3; app/lib/SupportQueue.php).
//   POST JSON, X-CSRF-Token:  {act: move, id, event, reason, owner?, cite?, kind?, detail?, until?}  → one status change, only through SupportQueue::apply()
//                             {act: save, id, subject?, category?, area?, priority?, reason?}         → the fields a person may change, one thread line each
//                             {act: merge, id, others[], reason?}  → each other ticket merged INTO this one (SupportQueue::merge; the refusals are the Work queue's words)
//                             {act: unmerge, id, others[], reason}  → Undo of a merge (the reason is required and kept on both tickets, 0184 §4)
//                             {act: link, id, others[], how: wait|group, reason}  → this ticket waits on one other (through apply(), Pending · Other ticket, one transaction with its link) or is grouped with them
//                             {act: task_all, id, others[], task}  → the same task on each ticked ticket, in one transaction; a merged or Closed ticket is skipped and said so
//                             {act: diagnose, id}                  → the Diagnostic: the ADR check and the duplicate check, each its own thread line with its evidence (r4a)
//                             {act: escalate, id, reason}          → tier +1, status Escalated, the route on the thread (r4a)
//                             {act: task_add, id, task} · {act: task_done, id, task_id, evidence}  → a task, and its done-with-evidence (r4a)
//                             {act: mark_done, id}                 → every task done: Resolving → Verifying (r4a)
//                             {act: actions, id, actions[], one?}  → typed actions through the one applier (SupportRun::applyActions; #2263 Release A); one: a single
//                                                                    page action, its refusal the page's error (B1: ✎ Done-when, Tier, Withdraw, Record ruling, Undo)
//                             {act: verify, id, reason?}           → #2263 B2: Verify now: the ticket's Done-when items sent to the code's read (support-live-read); the
//                                                                    results come back through the one applier and the status follows (SupportRun::verifyNow)
// Staff with Back-Office (Access::canOpen('backoffice')), the same audience as the page; anyone else is refused. Never a browser dialog: the page answers with TvAsk.say.
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/SupportQueue.php';

header('Cache-Control: no-store');
$me = Auth::currentUser();
if (!$me) Response::error('Sign in with your staff login.', 401, 'unauthenticated');
Response::requireMethod('POST');
Response::requireCsrf();
if (!class_exists('Access')) require_once __DIR__ . '/../../app/admin/Access.php';
require_once __DIR__ . '/../../app/lib/Workspaces.php';
if (!Access::canOpen('backoffice')) Response::error('Your department doesn\'t work in Back-Office.', 403, 'not_allowed');
$pdo = Database::connection();
$in = Response::jsonBody();
$who = trim((string) ($me['display_name'] ?? '')) !== '' ? trim((string) $me['display_name']) : 'Staff #' . (int) $me['id'];
$tz = (string) ($in['tz'] ?? '');
try {
    if ((string) ($in['act'] ?? '') === 'standing') {   // #2527 (ADR D, move 22470): read only, before the one-ticket lookup: each ticket's line, lateness, count and wheel, for the page's redraw (#2333)
        require_once __DIR__ . '/../../app/lib/SupportRun.php'; require_once __DIR__ . '/../../app/admin/support-console.php';
        $raw = is_array($in['ids'] ?? null) ? array_values($in['ids']) : [];
        $ids = array_values(array_unique(array_map('intval', array_filter($raw, fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v))))));   // Release & QA 4: a junk id is never read as another ticket
        if (!$raw || count($raw) > 100 || count($ids) !== count(array_unique(array_map('strval', $raw)))) Response::error('Send from 1 to 100 ticket ids, each a number.', 422, 'ids');
        $viewer = tv_support_viewer(); $out = [];
        foreach ($ids as $i) {
            if ($i < 1 || !($k = SupportQueue::ticket($pdo, $i))) continue;   // a ticket that isn't here is left out, never an error for the rest
            $s = SupportQueue::standing($pdo, $k, $viewer);   // masked per ticket for staff outside a restricted one (#2525)
            $out[$i] = ['kind' => $s['kind'], 'line' => $s['line'], 'over' => $s['over'], 'late' => $s['late'], 'running' => (bool) $s['running'], 'count' => tv_support_count_words($s['tasks'] ?? null)];
        }
        Response::success(['standing' => (object) $out]);
    }
    $id = (int) ($in['id'] ?? 0);
    $t = SupportQueue::ticket($pdo, $id);
    if (!$t) Response::error('That ticket isn\'t here.', 404, 'not_found');
    // #2525 fix d (22279): staff outside a restricted ticket get its number, status, owner and the sentence, never an act on it; the maker only reads
    if (method_exists('SupportQueue', 'access')) {
        $see = SupportQueue::access($pdo, $t);
        if ((string) ($in['act'] ?? '') === 'ask_pm') {   // {act: ask_pm, id}: staff outside a restricted ticket ask the Project Manager for it (x-private)
            if ($see === 'full') Response::error('You can already see this ticket.', 422, 'not_allowed');
            Response::success(['message' => SupportQueue::askToSee($pdo, $t, $who, $tz)]);
        }
        if ($see !== 'full') Response::error(SupportQueue::PRIVATE_LINE, 403, 'private');
        // the acts on several tickets (22519 (2)): every ticket named must be one this login reads in full, or nothing is done
        if (in_array((string) ($in['act'] ?? ''), ['merge', 'unmerge', 'link', 'task_all'], true)) {
            foreach (array_map('intval', (array) ($in['others'] ?? [])) as $o) {
                $ot = SupportQueue::ticket($pdo, $o);
                if ($ot && SupportQueue::access($pdo, $ot) !== 'full') Response::error(SupportQueue::PRIVATE_LINE, 403, 'private');
            }
        }
    } else {
        // #2549 (the CTO's ruling 22847): without the check of who can see a ticket, nothing is done on any ticket: it fails closed, never open
        Response::error(defined('SupportQueue::PRIVATE_LINE') ? SupportQueue::PRIVATE_LINE : 'This ticket is private to the people working on it. Ask the Project Manager if you need it.', 403, 'private');
    }
    // the one applier (SupportRun::applyActions): each action applied or refused with a thread line; a single refused action is the page's error
    $apply = function (array $acts, bool $strict = true) use ($pdo, $id, $who, $tz): array {
        require_once __DIR__ . '/../../app/lib/SupportRun.php';
        if (!$acts) throw new RuntimeException('Say what to do: one or more actions.');
        $rs = SupportRun::applyActions($pdo, $id, $acts, $who, 'page', $tz);
        if ($strict && !$rs[0]['ok']) throw new RuntimeException((string) preg_replace('/^Refused \([^)]*\): [a-z_]+: /', '', $rs[0]['line']));
        return $rs;
    };
    switch ((string) ($in['act'] ?? '')) {
        case 'move':
            $ev = (string) ($in['event'] ?? '');
            if (!isset(SupportQueue::moves($t)[$ev])) Response::error('A ticket in ' . $t['status'] . ' can\'t take that move.', 422, 'not_allowed');
            if (trim((string) ($in['reason'] ?? '')) === '') Response::error('Say why: it is kept on the thread.', 422, 'reason');
            $ctx = ['reason' => (string) $in['reason'], 'owner' => (string) ($in['owner'] ?? ''), 'cite' => (string) ($in['cite'] ?? ''), 'kind' => (string) ($in['kind'] ?? ''), 'detail' => (string) ($in['detail'] ?? ''), 'until' => (string) ($in['until'] ?? '')];
            // #2525 (22519 (4)): a private ticket isn't verified by code, so a person working on it (never its builder) records each item Go with its evidence
            if ($ev === 'verify_pass' && (string) ($t['visibility'] ?? 'restricted') !== 'staff') $ctx['items'] = array_values(array_filter((array) ($in['items'] ?? []), 'is_array'));
            $r = SupportQueue::apply($pdo, $id, $ev, $ctx, $who, $tz);
            Response::success(['message' => 'Moved: ' . $r['from'] . ' → ' . $r['to'] . '.', 'status' => $r['to']]);
        case 'save':
            $say = SupportQueue::save($pdo, $id, $in, $who, $tz);
            Response::success(['message' => $say === '' ? 'Nothing had changed.' : 'Saved: ' . $say . '.']);
        case 'merge':
            $done = []; foreach (array_map('intval', (array) ($in['others'] ?? [])) as $o) { $done[] = SupportQueue::merge($pdo, $o, $id, $who, $tz, (string) ($in['reason'] ?? '')); }
            if (!$done) Response::error('Tick the tickets to merge.', 422, 'not_allowed');
            Response::success(['message' => 'Merged ' . count($done) . ' into ' . $t['ticket_no'] . '.']);
        case 'unmerge':
            $n = 0; foreach (array_map('intval', (array) ($in['others'] ?? [])) as $o) { if (SupportQueue::unmerge($pdo, $o, $who, $tz, (string) ($in['reason'] ?? '')) === 'Restored.') $n++; }
            Response::success(['message' => $n === 1 ? 'Restored 1 ticket to the queue.' : 'Restored ' . $n . ' tickets to the queue.']);
        case 'link':
            Response::success(['message' => SupportQueue::link($pdo, $id, (array) ($in['others'] ?? []), (string) ($in['how'] ?? ''), $who, $tz, (string) ($in['reason'] ?? ''))]);
        case 'task_all':
            $r = SupportQueue::addTaskAll($pdo, (array) ($in['others'] ?? []), (string) ($in['task'] ?? ''), 'task', 'Support agent', $who, $tz); $n = $r['added'];
            $sk = []; foreach ($r['skipped'] as $no => $why) $sk[] = $no . ' (' . $why . ')';
            Response::success(['message' => ($n === 0 ? 'No task was added.' : 'Task added to ' . $n . ' ticket' . ($n === 1 ? '' : 's') . '.') . ($sk ? ' Skipped: ' . implode('; ', $sk) . '.' : ''), 'added' => $n, 'skipped' => $r['skipped']]);
        case 'diagnose':
            $r = SupportQueue::diagnose($pdo, $id, $who, $tz);
            Response::success(['message' => 'Diagnostic run ' . $r['run'] . ': ' . ($r['go'] ? 'Go. ' : 'see the thread. ') . 'Two lines were added to the thread.', 'run' => $r['run'], 'go' => $r['go']]);
        case 'escalate':
            Response::success(['message' => SupportQueue::escalate($pdo, $id, (string) ($in['reason'] ?? ''), $who, $tz)]);
        case 'task_add':   // #2263 Release A: a person's buttons send the same typed actions as code and agents, through the one applier
            $r = $apply([['type' => 'task_add', 'task' => (string) ($in['task'] ?? ''), 'action' => 'task', 'agent' => 'Support agent']]);
            Response::success(['message' => 'Task added.']);
        case 'task_done':
            $apply([['type' => 'task_done', 'task_id' => (int) ($in['task_id'] ?? 0), 'evidence' => (string) ($in['evidence'] ?? '')]]);
            Response::success(['message' => 'Done.']);
        case 'brief_mark':   // #2529: Jason's Review or Decide mark, his view only: no thread line, approves nothing (move 22186 (1))
            try { SupportQueue::markBrief($pdo, $id, (int) ($in['line'] ?? 0), (string) ($in['step'] ?? ''), (int) $me['id']); }
            catch (RuntimeException $x) { Response::error($x->getMessage(), 422, 'not_marked'); }
            Response::success(['message' => 'Marked.']);
        case 'actions':   // {act: actions, id, actions: [{type, ...}]}: typed actions (set_field, ruling, task_add, task_withdraw, task_done, move, reply, release, undo)
            $acts = array_values(array_filter((array) ($in['actions'] ?? []), 'is_array'));
            // #2263 B1: the tier is the Project Manager's and the Founder's only (Access::can('support.tier') and the role); so is the Undo of a tier change
            foreach ($acts as $a) {
                $isTier = ($a['type'] ?? '') === 'set_field' && ($a['field'] ?? '') === 'tier';
                if (($a['type'] ?? '') === 'undo') { $q = $pdo->prepare('SELECT undo_data FROM support_thread WHERE id = ? AND ticket_id = ?'); $q->execute([(int) ($a['line_id'] ?? 0), $id]); $u = json_decode((string) $q->fetchColumn(), true); $isTier = is_array($u) && ($u['field'] ?? '') === 'tier'; }
                if ($isTier) { require_once __DIR__ . '/../../app/lib/SupportRun.php'; $tw = SupportRun::tierWhy(); if ($tw !== '') Response::error($tw . '.', 403, 'not_allowed'); }
                if (($a['type'] ?? '') === 'task_withdraw') require_once __DIR__ . '/../../app/lib/SupportRun.php';
                if (($a['type'] ?? '') === 'task_withdraw' && ($wk = SupportRun::task($pdo, (int) ($a['task_id'] ?? 0))) && (int) $wk['ticket_id'] === $id && ($ww = SupportRun::mayWithdrawBrief($pdo, $wk)) !== '') Response::error($ww . '.', 403, 'not_allowed');   // #2529: move 21931 (1)
            }
            $rs = $apply($acts, !empty($in['one']));
            $okN = count(array_filter($rs, fn ($x) => $x['ok']));
            if (!empty($in['one'])) Response::success(['message' => isset($rs[0]['say']) ? $rs[0]['say'] : 'Done: ' . rtrim((string) preg_replace('/^Applied \([^)]*\): [a-z_]+: /', '', $rs[0]['line']), '.') . '.' . ($rs[0]['type'] !== 'undo' ? ' Undo is on its thread line.' : ''), 'results' => $rs]);
            Response::success(['message' => $okN . ' of ' . count($rs) . ' applied.', 'results' => $rs]);
        case 'verify':   // #2263 B2: Verify now (code, not a task: the queue's pause does not hold it); greyed on the page with the same reason it is refused with here
            require_once __DIR__ . '/../../app/lib/SupportRun.php';
            Response::success(['message' => SupportRun::verifyNow($pdo, $id, $who, (string) ($in['reason'] ?? ''), $tz)]);
        case 'task_run':   // r5f: a No-go task run again by its agent (the only button; nobody ticks a task); #2263 A2: its owner's answer to its one question
            require_once __DIR__ . '/../../app/lib/SupportRun.php';
            Response::success(['message' => SupportRun::rerun($pdo, (int) ($in['task_id'] ?? 0), $id, $tz, $who)]);
        case 'mark_done':
            Response::success(['message' => SupportQueue::markDone($pdo, $id, $who, $tz)]);
        case 'reply':   // Respond (0184 §5): checked, sent through Notify, delivered only when Pulse has it and the email went; a bounce escalates
            // #2531 (move 22274): words the check holds back are answered as held, with nothing sent or written; they go only once edited (never overridden)
            if (($held = SupportQueue::replyHeld($pdo, trim((string) ($in['body'] ?? '')))) !== '') Response::error($held, 422, 'reply_held', ['held' => hash('sha256', trim((string) ($in['body'] ?? '')))]);
            $r = SupportQueue::reply($pdo, $id, (string) ($in['body'] ?? ''), $who, $tz);
            Response::success(['message' => $r['message'], 'delivered' => $r['delivered']]);
        case 'note':   // #2531: Record what someone said, its own action (P2): kept on the thread, sent to nobody
            Response::success(['message' => SupportQueue::note($pdo, $id, (string) ($in['said_by'] ?? ''), (string) ($in['where'] ?? ''), (string) ($in['body'] ?? ''), $who, $tz)]);
        case 'inbound':   // what the requester wrote to us by mail, kept on the thread (no inbound channel yet)
            Response::success(['message' => SupportQueue::inbound($pdo, $id, (string) ($in['body'] ?? ''), (string) ($in['from'] ?? ''), $tz)]);
        default: Response::error('Say what to do: move, save, merge, unmerge, link, task_all, diagnose, escalate, task_add, task_done, actions, verify, task_run, mark_done, reply, note or inbound.', 422, 'bad_act');
    }
} catch (RuntimeException $x) {
    Response::error($x->getMessage(), 422, 'not_allowed');
}
