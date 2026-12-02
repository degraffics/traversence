1. Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'order-check'];
```

### applies (changed)
```php
    /** Does this step have work on this ticket? */
    public static function applies(PDO $pdo, string $step, array $t): bool
    {
        if (!self::built($step)) return false;   // a rule entry without its code: nothing to do until its agent's release
        $tk = (string) ($t['ticket'] ?? 'work'); $sg = (string) ($t['stage'] ?? '');
        if ($step === 'gate') return $tk === 'work' && $sg === 'planning' && !self::openProposal($pdo, (int) $t['id'], 'gate')
            && (GaugeTasks::gate($pdo, $t) === [] || (self::mode($pdo, 'gate') === 'act' && self::takesItself($pdo, $t) && GaugeTasks::gate($pdo, $t) === ['someone to have it (Take it)']));
        if ($step === 'handoff') return $tk === 'work' && $sg === 'building' && trim((string) $t['goal']) !== '' && trim((string) ($t['build_brief'] ?? '')) === '' && (string) $t['rel'] === '';
        if ($step === 'audit') return false;   // the audit is its own daily job, not one ticket's step
        if ($step === 'brief') { if ($tk !== 'resolution' || $sg !== 'brief') return false; return self::briefDraft($pdo, $t) !== []; }
        if ($step === 'sequence') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && (int) ($t['priority'] ?? 0) === 0
            && !self::openProposal($pdo, (int) $t['id'], 'sequence') && !self::dismissedBefore($pdo, (int) $t['id'], 'sequence', 0) && self::sequenceFor($pdo, $t) !== null;
        if ($step === 'stall') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'stall') && self::stallFor($pdo, $t) !== null;
        // the Order & Fulfillment Lead (role 17): an order ticket in Customer Service's lane whose Done when nobody has written yet
        // (so its Accept never writes over a person's words); once per ticket: a dismissed proposal isn't made again
        if ($step === 'order-check') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && trim((string) ($t['done_when'] ?? '')) === ''
            && !self::openProposal($pdo, (int) $t['id'], 'order-check') && !self::dismissedBefore($pdo, (int) $t['id'], 'order-check', 0) && self::orderChecks($pdo, $t) !== [];
        return false;
    }
```

### orderChecks (added, after sequenceFrom)
```php
    /**
     * The Order & Fulfillment Lead's checks for an order ticket (role 17, its order-check step): proof, work order, fulfilment.
     * From the ticket's own record only (its words and what they name, through TeamRoster): it reads no order, payment or ledger
     * row and never moves money. [key => [name, what to check]], [] when the ticket isn't in Customer Service's lane or names no order.
     */
    public static function orderChecks(PDO $pdo, array $t): array
    {
        try { if (TeamRoster::lane($pdo, $t) !== 'customer-service-manager') return []; $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) { return []; }
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        return self::orderChecksFrom($tg, $text);
    }
```

### orderChecksFrom (added, after orderChecks)
```php
    /**
     * orderChecks' rule, without the database: each check its targets (lib:, table:, path: by its start, job:) or its words name;
     * a ticket that names an order but none of the three gets all three. Code only (STEP_AI: none listed, so code).
     */
    public static function orderChecksFrom(array $targets, string $text): array
    {
        $rules = [
            'proof' => ['Proof', 'the proof on file is the one the customer approved: its files, its version, who approved it and when',
                ['lib:proofs', 'lib:orderfiles', 'table:order_files'], '/\b(proofs?|artwork)\b/i'],
            'work_order' => ['Work order', 'the work order matches the order: its lines, quantities, options and production notes',
                ['lib:workorders', 'table:work_orders', 'path:/admin/backoffice/production'], '/\b(work[- ]orders?|production)\b/i'],
            'fulfilment' => ['Fulfilment', 'how it reaches the customer (shipping or pickup) is recorded and the order\'s events show each step',
                ['lib:orders', 'lib:clientorders', 'table:orders', 'table:order_lines', 'table:order_events', 'path:/order.php', 'path:/user/orders.php', 'path:/admin/orders', 'path:/admin/client-order.php', 'job:got_it_tick', 'job:qb_orders_tick'],
                '/\b(fulfil(l)?(ment|ed)?|ship(ping|ped|ment)?|deliver(y|ed)?|pick-?up|tracking)\b/i'],
        ];
        $have = array_map(fn ($x) => strtolower(trim((string) $x)), $targets); $out = [];
        foreach ($rules as $k => [$name, $do, $hits, $re]) {
            $hit = preg_match($re, $text) === 1;
            foreach ($hits as $h) foreach ($have as $tg) if (str_starts_with($h, 'path:') ? str_starts_with($tg, $h) : $tg === $h) $hit = true;
            if ($hit) $out[$k] = [$name, $do];
        }
        if (!$out && preg_match('/\b(orders|order #?\d+|an order|the order|customer order|client order)\b/i', $text)) foreach ($rules as $k => [$name, $do]) $out[$k] = [$name, $do];
        return $out;
    }
```

### orderCheckWords (added, after orderChecksFrom)
```php
    /** The checks as the Done when words a person's Accept writes (only while the ticket's Done when is empty). */
    public static function orderCheckWords(array $checks): string
    {
        $L = ['Order checks (the Order & Fulfillment Lead, role 17). Reading only: it never moves money.']; $i = 0;
        foreach ($checks as [$name, $do]) $L[] = (++$i) . '. ' . $name . ': ' . $do . '.';
        return mb_substr(implode("\n", $L), 0, 1000);
    }
```

### run (changed)
```php
    /** Do the step, log it, and return the line. */
    public static function run(PDO $pdo, array $t, string $step, array $role): string
    {
        self::ensure($pdo);
        [, $name, $action, $def] = self::STEPS[$step];
        $who = TeamRoster::actor($role); $id = (int) $t['id'];
        [$ok, $no] = TeamRoster::can($role, $action, $def);
        if (!$ok) return self::log($pdo, $role, $id, $step, 'its permissions', '', 'refused', $no . ' (Permissions: ' . $action . ')');
        $cost = (int) (self::STEP_COST_MICROS[$step] ?? 0);   // the spending limit per agent (Piece 3, P3-4)
        if ($cost > 0 && self::spentThisMonth($pdo, (string) $role['slug']) + $cost > self::spendLimit($pdo, (string) $role['slug']))
            return self::log($pdo, $role, $id, $step, 'its spending limit', '', 'refused', 'It would spend $' . number_format($cost / 1e6, 2) . ', over this month\'s limit for ' . $role['name'] . ' ($' . number_format(self::spendLimit($pdo, (string) $role['slug']) / 1e6, 2) . ').');
        try {
            if ($step === 'gate' && self::mode($pdo, 'gate') === 'propose') {   // at Planning: a proposal a person accepts (Jason, 2026-11-25)
                return self::log($pdo, $role, $id, $step, 'its goal, Done when, decisions and owner' . self::laneSeen($pdo, $t), 'Proposed: ready for Building (its gate passes)', 'proposed', '', ['move' => 'building'], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'gate') {
                $took = trim((string) $t['owner']) === '' && self::takesItself($pdo, $t);   // an audit-raised ticket: it takes it first
                if ($took) $pdo->prepare('UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND owner = \'\'')->execute([mb_substr($who, 0, 80), $id]);
                try { $msg = GaugeTasks::move($pdo, $id, 'building', $who, 'its gate passed: a goal, Done when, its decisions and someone who has it'); }
                catch (RuntimeException $x) { if ($took) $pdo->prepare('UPDATE control_gauge_tasks SET owner = \'\', owner_at = NULL WHERE id = ?')->execute([$id]); throw $x; }
                return self::log($pdo, $role, $id, $step, 'its goal, Done when, decisions and owner' . self::laneSeen($pdo, $t), ($took ? 'Took it (the audit raised it); ' . lcfirst($msg) : $msg), 'done', '', null,
                    $took ? 'Moves it back to Planning and gives it back to nobody' : 'Moves it back to Planning', $took ? ['to' => 'planning', 'owner' => ''] : ['to' => 'planning'], 'task:' . $id);
            }
            if ($step === 'handoff') {
                $brief = self::buildBrief($pdo, $t);
                $was = (string) $t['owner'];
                $pdo->prepare('UPDATE control_gauge_tasks SET build_brief = ?, owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$brief, mb_substr($who, 0, 80), $id]);
                $to = self::briefFor($pdo, ['build_brief' => $brief] + $t);   // Implementation on: straight to a build session (Jason, 2026-11-25), behind the fence (P3-6)
                $said = $to === 'build' ? 'straight to a build session' : ($to === 'founder' ? 'front end: waiting for you (it reaches a public page: ' . mb_substr(implode(', ', self::frontOf($pdo, ['build_brief' => $brief] + $t)), 0, 160) . ')' : 'with the session manager');
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' build brief written; ' . $said . ' (hourly report, build-requests.json)', $who);
                return self::log($pdo, $role, $id, $step, 'its scope, decisions and steps' . ($to !== 'session manager' ? ', and how far it reaches (the fence)' : ''), 'Wrote its build brief; ' . $said . ' at the next hourly report', 'done', '', null,
                    'Takes the brief back and gives the ticket back to ' . ($was !== '' ? $was : 'nobody'), ['owner' => $was], 'task:' . $id);
            }
            if ($step === 'brief') {
                $d = self::briefDraft($pdo, $t);
                return self::log($pdo, $role, $id, $step, 'its words, its decisions and the boundary', 'Proposed ' . count($d) . ' part' . (count($d) === 1 ? '' : 's') . ' of its brief: ' . implode(', ', array_map(fn ($k) => strtolower(GaugeTasks::BRIEF[$k][0]), array_keys($d))), 'proposed', '', $d,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'sequence') {   // code settles it (STEP_AI: code only), or applies() gave it no work
                $s = self::sequenceFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'what it depends on' . self::laneSeen($pdo, $t), 'Proposed: Priority ' . $s[0] . ' (' . $s[1] . ')', 'proposed', '', ['priority' => $s[0], 'why' => $s[1]],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'stall') {
                $s = self::stallFor($pdo, $t); if (!$s) return '';
                $seen = 'its stage, its age and its gate' . self::laneSeen($pdo, $t);
                if ($s['level'] === 'session') {   // code couldn't unstick it: the next rung of STEP_AI (the API only once its counter is live)
                    $via = self::route('stall', false);
                    $ask = self::prompt('stall', ['id' => $id, 'what' => (string) $t['what'], 'stage' => $s['stage_name'], 'days' => $s['days'], 'priority' => (int) ($t['priority'] ?? 0),
                        'lane' => $s['lane'], 'missing' => implode(', ', $s['missing']), 'child' => $s['child'], 'adrs' => implode(', ', array_map(fn ($a) => $a['adr'], GaugeTasks::adrs($pdo, $id)))]);
                    return self::log($pdo, $role, $id, $step, $seen, 'Asked a ' . ($via === 'api' ? 'focused API call' : 'session') . ': still stuck ' . $s['days'] . ' days at ' . $s['stage_name'] . ', and its Unstick ticket (task #' . $s['child'] . ') too', 'proposed', '',
                        ['route' => $via === 'api' ? 'api' : 'session', 'child' => (int) $s['child'], 'ask' => $ask], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
                }
                $u = self::unstickWords($t, $s);
                if (self::mode($pdo, 'stall') === 'propose')
                    return self::log($pdo, $role, $id, $step, $seen, 'Proposed: open "' . mb_substr($u['what'], 0, 120) . '" in its lane', 'proposed', '', ['unstick' => $u], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
                $cid = self::unstick($pdo, $t, $u, $who);
                return self::log($pdo, $role, $id, $step, $seen, 'Opened task #' . $cid . ' to unstick it (' . $s['days'] . ' days at ' . $s['stage_name'] . '), in ' . $s['lane'] . '\'s lane', 'done', '', null,
                    'Withdraws task #' . $cid, ['withdraw' => $cid], 'task:' . $cid);
            }
            if ($step === 'order-check') {   // proposes at every ceiling (STEP_AT), code only; reading only: it never moves money
                $c = self::orderChecks($pdo, $t); if (!$c) return '';
                return self::log($pdo, $role, $id, $step, 'what it names: proof, work order, fulfilment' . self::laneSeen($pdo, $t), 'Proposed ' . count($c) . ' order check' . (count($c) === 1 ? '' : 's') . ': ' . implode(', ', array_map(fn ($x) => strtolower($x[0]), $c)), 'proposed', '',
                    ['checks' => array_keys($c), 'done_when' => self::orderCheckWords($c)], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### accept (changed)
```php
    /** Accept a proposal: a move made as the person who accepts (through its gate), or a brief's parts applied as their Edit (History kept, only where still empty). */
    public static function accept(PDO $pdo, int $rid, string $who, string $tz = ''): string
    {
        $r = self::get($pdo, $rid); if (!$r || $r['state'] !== 'proposed') throw new RuntimeException('That isn\'t a proposal.');
        if ($r['settled_at'] !== null) throw new RuntimeException('It\'s already ' . ($r['undone_at'] !== null ? 'dismissed' : 'accepted') . '.');
        $p = json_decode((string) $r['proposal'], true) ?: [];
        $settle = function () use ($pdo, $rid, $who) { $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]); };
        if ($r['step'] === 'gate') {
            $msg = GaugeTasks::move($pdo, (int) $r['task_id'], (string) ($p['move'] ?? 'building'), $who, 'accepting the Project Manager\'s proposal (run #' . $rid . ')', $tz);
            $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]);
            return 'Accepted: ' . $msg;
        }
        if ($r['step'] === 'sequence') {   // a priority applied as the accepting person's Edit, only where nobody set one
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            if ((int) ($t['priority'] ?? 0) > 0) { $settle(); return 'Accepted, and left as a person set it: Priority ' . (int) $t['priority'] . '.'; }
            $msg = GaugeTasks::edit($pdo, (int) $r['task_id'], ['priority' => (string) (int) ($p['priority'] ?? 0)], $who . ' (accepting system · Project Manager)', $tz);
            $settle();
            return 'Accepted: Priority ' . (int) ($p['priority'] ?? 0) . '. ' . $msg;
        }
        if ($r['step'] === 'stall') {
            if (($p['route'] ?? '') !== '') {   // the person takes the question to a session (or the session manager answers it)
                $settle();
                ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' taken to a ' . ($p['route'] === 'api' ? 'focused API call' : 'session') . ' with the Project Manager\'s question (run #' . $rid . ')', $who, '', $tz);
                return 'Accepted: the Project Manager\'s question goes with it. Its answer is recorded on the ticket.';
            }
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to unstick.');
            $cid = self::unstick($pdo, $t, (array) ($p['unstick'] ?? []), $who, $tz);
            $settle();
            return 'Accepted: task #' . $cid . ' opened to unstick it, in its lane.';
        }
        if ($r['step'] === 'order-check') {   // the checks become its Done when as the accepting person's Edit (History kept), only while it's empty; no money moves
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            $words = trim((string) ($p['done_when'] ?? '')); if ($words === '') throw new RuntimeException('That proposal holds no checks.');
            if (trim((string) ($t['done_when'] ?? '')) !== '') { $settle(); return 'Accepted, and its Done when left as a person wrote it.'; }
            // ASSUMPTION (not seen in the attached files): GaugeTasks::edit() takes 'done_when' as it takes 'priority' (the column
            // buildBrief() reads) and keeps the old words in the ticket's History. The session checks this before it ships.
            $msg = GaugeTasks::edit($pdo, (int) $r['task_id'], ['done_when' => $words], $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', $tz);
            $settle();
            return 'Accepted: its order checks are its Done when. ' . $msg;
        }
        $b = GaugeTasks::brief($pdo, (int) $r['task_id']) ?? []; $n = 0; $kept = [];
        foreach ($p as $k => $v) { if (trim((string) ($b[$k] ?? '')) !== '') { $kept[] = strtolower(GaugeTasks::BRIEF[$k][0]); continue; } GaugeTasks::briefEdit($pdo, (int) $r['task_id'], $k, (string) $v, $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', $tz); $n++; }
        $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]);
        return 'Accepted: ' . $n . ' part' . ($n === 1 ? '' : 's') . ' of the brief filled, kept in its History.' . ($kept ? ' Left as a person wrote it: ' . implode(', ', $kept) . '.' : '');
    }
```

## Test
```php
<?php
// tools/team-tests/team-orders-db.php — the Order & Fulfillment Lead's order-check step (agent 30): its rule without a database,
// then, ON STAGING ONLY, against a database. It makes its own tickets on gauge area:orders-test, proposes, accepts and dismisses
// on them, and withdraws them at the end. It reads no order, payment or ledger row, never switches the runner, never touches the
// ceiling or the tree, writes no roster row, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-orders-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (nothing in ruleData changed)
[$slug, , $act, $def] = TeamRunner::STEPS['order-check'];
check('built: order-check is in BUILT', TeamRunner::built('order-check'));
check('its row: orders, team.order-check, Staff, no department', $slug === 'orders' && $act === 'team.order-check' && $def === ['min' => 'staff', 'depts' => []]);
check('proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['order-check'])) === ['propose'] && count(TeamRunner::STEP_AT['order-check']) === count(TeamRunner::CEILINGS));
check('costs $0 and is code only', TeamRunner::STEP_COST_MICROS['order-check'] === 0 && !isset(TeamRunner::STEP_AI['order-check']) && TeamRunner::route('order-check', true) === 'code');

// the rule, without a database
check('proof from what it names', array_keys(TeamRunner::orderChecksFrom(['lib:Proofs'], '')) === ['proof']);
check('work order from its words', array_keys(TeamRunner::orderChecksFrom([], 'The work order for order #4411 is short')) === ['work_order']);
check('fulfilment from a page it names', isset(TeamRunner::orderChecksFrom(['path:/user/orders.php'], '')['fulfilment']));
check('fulfilment from its words', isset(TeamRunner::orderChecksFrom([], 'the shipping never came')['fulfilment']));
check('only "the order" named: all three checks', count(TeamRunner::orderChecksFrom([], 'Check the order for Main St Cafe')) === 3);
check('"in order to" names no order', TeamRunner::orderChecksFrom([], 'Rename a label in order to read better') === []);
check('its words say it never moves money', str_contains(TeamRunner::orderCheckWords(TeamRunner::orderChecksFrom(['lib:Proofs'], '')), 'never moves money'));

if (!Staging::here()) { echo "SKIP: the database part is staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'orders-tests'; $made = [];
// a stand-in for the role with the level its approved step asks for (Staff, no department): the live role's level is the session's to set
$role = ['slug' => 'orders', 'name' => 'Order & Fulfillment Lead', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => '', 'reports_to' => 'customer-service-manager'];

// an unowned order ticket in Customer Service's lane: proposed, never acted
$a = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': the proof on /user/orders.php is not the one approved', 'test', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
check('routes to Customer Service\'s lane', TeamRoster::lane($pdo, $t) === 'customer-service-manager');
check('applies to an unowned order ticket at Planning', TeamRunner::applies($pdo, 'order-check', $t));
TeamRunner::run($pdo, $t, 'order-check', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run proposes, never acts', ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null);
check('proposal holds the proof check', in_array('proof', $p['checks'] ?? [], true));
check('it touched only its ticket', ($r['touches'] ?? '') === 'task:' . $a);
check('no second proposal while one is open', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $a)));
$threw = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $threw = true; }
check('a proposal has no Undo: Accept or Dismiss', $threw);
TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
check('accept writes its Done when (a person\'s Edit)', str_contains((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? ''), 'Proof'));
$threw = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $threw = true; }
check('accepted once only', $threw);

// a person's Done when is never written over
$b = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': the work order on /admin/orders is short', 'test', 'tests', $who, 0); $made[] = $b;
GaugeTasks::edit($pdo, $b, ['done_when' => 'A person wrote this'], $who);
check('never over a person\'s Done when', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked; a dismissed proposal isn't made again
$c = GaugeTasks::add($pdo, 'area:orders-test', 'Orders test ' . uniqid() . ': fulfilment of the order on /user/orders.php is late', 'test', 'tests', $who, 0); $made[] = $c;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $c]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $c)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$c]);
TeamRunner::run($pdo, GaugeTasks::task($pdo, $c), 'order-check', $role);
$rc = TeamRunner::runs($pdo, $c, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($rc['id'] ?? 0), $who);
check('dismiss changes nothing', trim((string) (GaugeTasks::task($pdo, $c)['done_when'] ?? '')) === '');
check('a dismissed proposal isn\'t made again', !TeamRunner::applies($pdo, 'order-check', GaugeTasks::task($pdo, $c)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'orders-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Order & Fulfillment Lead's "order check" do, and can it touch an order's money?
The Order & Fulfillment Lead suggests which checks an order ticket needs: the proof (that the file on hand is the one the customer approved), the work order (that it matches the order's lines and options) and fulfilment (that shipping or pickup is recorded and the order's history shows each step). It only looks at the ticket itself. It never opens a payment, a refund or the ledger, and it never moves money. You'll see its suggestion on a Work ticket in the Customer Service lane, but only when nobody has written that ticket's Done when yet. Press Accept to make the checks the ticket's Done when. That counts as your Edit, and the old words stay in its History. Press Dismiss to leave everything as it is, and it won't suggest those checks on that ticket again. It never takes a ticket that a person has.

## release.json
```json
{
  "ticket": "Agent online 30 (wave 3): Order & Fulfillment Lead (17)",
  "title": "The Order & Fulfillment Lead's order-check step",
  "why": "Row 30 of team-agents-rules.md: order-check proposes an order ticket's checks (proof, work order, fulfilment), reading only, never moving money, at every ceiling. Its rule entries are already live and approved; this adds only its code, so the decision tree's fingerprint stays.",
  "changes": [
    {"what": "BUILT names order-check", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): an unowned Work ticket at Planning or Building in Customer Service's lane, Done when empty, no open or dismissed order-check proposal", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): proposes the checks (no act branch), logged through self::log with touches task:<id>", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): writes the checks as the accepting person's Edit of Done when, only while it is empty", "where": "app/lib/TeamRunner.php"},
    {"what": "orderChecks, orderChecksFrom, orderCheckWords: the checks from the ticket's own record, code only", "where": "app/lib/TeamRunner.php"},
    {"what": "Test: the rule and the database path, staging only", "where": "tools/team-tests/team-orders-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "Nothing in ruleData() changes. Cost $0: no outside service, no paid AI. No migration, no new SQL. The role orders needs its level (Staff, no department) set by the session before the step runs. undo() is unchanged because a proposal has no Undo: Accept or Dismiss. Assumption to verify: GaugeTasks::edit accepts 'done_when'."
}
```

## Not verified
- Whether GaugeTasks::edit() accepts 'done_when' and keeps History (marked as an assumption in accept()).
- That the queue rows carry 'done_when', and that a new ticket starts at Planning.
- The fingerprint is unchanged after the edit (compare to the live value on staging).
- Access::canAs allows team.order-check for Staff with no department by its default.
- The test leaves its settled or dismissed team_runs rows behind; none of this was run.