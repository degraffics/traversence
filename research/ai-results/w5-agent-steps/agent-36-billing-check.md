Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'billing-check'];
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
        // Finance, Tax & Billing Ops (role 19, row 36): once per ticket, only a Work ticket that touches money; it only ever proposes
        if ($step === 'billing-check') return $tk === 'work' && in_array($sg, ['planning', 'building'], true)
            && !self::billingProposed($pdo, (int) $t['id']) && self::billingChecks($pdo, $t) !== [];
        return false;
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
            if ($step === 'billing-check') {   // proposes at every ceiling (STEP_AT); code only, $0; reads the ticket, writes nothing but its run
                $c = self::billingChecks($pdo, $t); if (!$c) return '';
                $names = ['tax' => 'tax', 'sandbox' => 'sandbox isolation', 'billing' => 'billing accuracy'];
                return self::log($pdo, $role, $id, $step, 'what it touches: ' . mb_substr(implode(', ', TeamRoster::ticketTargets($t)) ?: 'its words', 0, 200) . self::laneSeen($pdo, $t),
                    'Proposed ' . count($c) . ' check' . (count($c) === 1 ? '' : 's') . ': ' . implode(', ', array_map(fn ($k) => $names[$k] ?? $k, array_keys($c))), 'proposed', '', ['checks' => $c],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### billingChecks (added, after sequenceFrom)
```php
    /**
     * The Finance, Tax & Billing Ops step (role 19; team-agents-rules.md row 36): the tax, sandbox-isolation and billing-accuracy
     * checks for a ticket that touches money, from its own record (targets, words, lane). Reading only: it never moves money.
     * [] when it touches no money (then nothing is proposed).
     */
    public static function billingChecks(PDO $pdo, array $t): array
    {
        try { $tg = TeamRoster::ticketTargets($t); $lane = TeamRoster::lane($pdo, $t); } catch (Throwable $x) { return []; }
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
        return self::billingChecksFrom($tg, $text, $lane === 'accounting-manager');
    }
```

### billingChecksFrom (added, after billingChecks)
```php
    /** billingChecks' rule, without the database: key => the check's words, or []. */
    public static function billingChecksFrom(array $targets, string $text, bool $accountingLane = false): array
    {
        $svc = []; $tbl = []; $money = false;
        foreach ($targets as $tg) {
            if (self::touches([(string) $tg]) !== 'money') continue;
            $money = true; [$k, $v] = array_pad(explode(':', (string) $tg, 2), 2, '');
            if ($k === 'svc') $svc[] = strtolower(trim($v)); elseif ($k === 'table') $tbl[] = trim($v);
        }
        if (preg_match_all('/\b(quickbooks|stripe|square)\b/i', $text, $m)) foreach ($m[1] as $s) $svc[] = strtolower($s);
        $words = (bool) preg_match('/\b(tax|taxes|vat|gst|billing|invoices?|refunds?|charges?|charged|subscriptions?|payouts?)\b/i', $text);
        if (!$money && !$accountingLane && !$words) return [];
        $svcS = $svc ? implode(', ', array_map(fn ($s) => ['quickbooks' => 'QuickBooks', 'stripe' => 'Stripe', 'square' => 'Square'][$s] ?? $s, array_values(array_unique($svc)))) : 'QuickBooks, Stripe or Square';
        $tblS = $tbl ? implode(', ', array_values(array_unique($tbl))) : 'order_ledger and subscription_charges';
        return [
            'tax' => 'Tax: on staging, a sample order\'s tax on each line and its total read the same before and after the change, or differ only as the ticket says',
            'sandbox' => 'Sandbox isolation: on staging, no call to ' . $svcS . ' leaves for real (StagingGate holds it, or it uses the sandbox\'s keys): no charge, refund, invoice or payout',
            'billing' => 'Billing accuracy: ' . $tblS . ' still add up to the order lines and the plan\'s price; no double charge; a refund stays a record until Jason\'s OK (decisions/0178)',
        ];
    }
```

### billingProposed (added, after billingChecksFrom)
```php
    /** Has billing-check proposed on this ticket before (open, accepted or dismissed)? Once per ticket; unreadable counts as yes (it does nothing). */
    private static function billingProposed(PDO $pdo, int $task): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'billing-check' AND state = 'proposed' LIMIT 1"); $st->execute([$task]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }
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
        if ($r['step'] === 'billing-check') {   // the checks go to the ticket's History as the accepting person's; no field, no money, no owner is touched
            // Writing them as the ticket's own steps needs a GaugeTasks step writer this file doesn't call (ASSUMPTION: none is
            // used here; a later release may add one). Until then the logbook line is the record a person works from.
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            $c = array_values(array_map('strval', (array) ($p['checks'] ?? [])));
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . (int) $r['task_id'] . ' billing checks accepted (run #' . $rid . '): ' . implode(' · ', $c), 0, 380), $who, '', $tz);
            $settle();
            return 'Accepted: ' . count($c) . ' check' . (count($c) === 1 ? '' : 's') . ' kept in the ticket\'s History for a person to work. Nothing was charged, refunded or changed.';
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
// tools/team-tests/team-finance-db.php — Finance, Tax & Billing Ops' billing-check step (agent 36) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:fin-test, runs the step as the finance role, accepts one proposal and dismisses another,
// and withdraws its tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no
// outside call or payment. Run on staging: php tools/team-tests/team-finance-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (row 36): unchanged
check('rule: finance role, team.billing-check, Staff, no department', TeamRunner::STEPS['billing-check'][0] === 'finance' && TeamRunner::STEPS['billing-check'][2] === 'team.billing-check' && TeamRunner::STEPS['billing-check'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['billing-check'])) === ['propose'] && count(TeamRunner::STEP_AT['billing-check']) === 4);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['billing-check'] === 0 && !isset(TeamRunner::STEP_AI['billing-check']));
check('built: named in BUILT', TeamRunner::built('billing-check'));

// the rule without the database
$c = TeamRunner::billingChecksFrom(['lib:Billing', 'table:subscription_charges', 'svc:stripe'], 'fix the plan charge');
check('pure: money targets give tax, sandbox and billing', array_keys($c) === ['tax', 'sandbox', 'billing']);
check('pure: names the service and the table it saw', str_contains($c['sandbox'], 'Stripe') && str_contains($c['billing'], 'subscription_charges'));
check('pure: no money, no checks', TeamRunner::billingChecksFrom(['path:/faq.php'], 'fix a typo in the FAQ') === []);
check('pure: tax words alone are enough', TeamRunner::billingChecksFrom([], 'the sales tax shows twice') !== []);
check('pure: the Accounting lane alone is enough', TeamRunner::billingChecksFrom([], 'tidy up', true) !== []);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'finance-tests'; $made = [];
$count = function (string $table) use ($pdo): ?int { try { return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(); } catch (Throwable $x) { return null; } };
$moneyBefore = [$count('order_ledger'), $count('subscription_charges'), $count('order_refund_requests'), $count('orders')];

// assumption for the test: a role row as TeamRoster::can reads it (Staff, no department, as row 36 asks)
$role = ['slug' => 'finance', 'name' => 'Finance, Tax & Billing Ops', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => ''];

$a = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: plan charge rounding ' . uniqid(), 'app/lib/Billing.php rounds the monthly charge', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
check('the test ticket is a Work ticket at Planning or Building', in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true));
check('applies: a ticket that touches Billing', TeamRunner::applies($pdo, 'billing-check', $t));

$n = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: FAQ typo ' . uniqid(), 'a typo on /faq.php', 'tests', $who, 0); $made[] = $n;
check('applies: not a ticket that touches no money', !TeamRunner::applies($pdo, 'billing-check', GaugeTasks::task($pdo, $n)));

$line = TeamRunner::run($pdo, $t, 'billing-check', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: a proposal, logged (' . $line . ')', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'billing-check');
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run: proposes the three checks', array_keys((array) ($p['checks'] ?? [])) === ['tax', 'sandbox', 'billing']);
$t2 = GaugeTasks::task($pdo, $a);
check('run: the ticket is unchanged (stage, owner, priority, words)', $t2['stage'] === $t['stage'] && $t2['owner'] === $t['owner'] && $t2['priority'] === $t['priority'] && $t2['why'] === $t['why']);
check('run: no undo (a proposal changes nothing)', (string) ($r['undo_data'] ?? '') === '' && (int) ($r['cost_micros'] ?? -1) === 0);
check('applies: not again while its proposal is open', !TeamRunner::applies($pdo, 'billing-check', $t2));

$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
check('accept: settled (' . $msg . ')', TeamRunner::get($pdo, (int) $r['id'])['settled_at'] !== null);
$t3 = GaugeTasks::task($pdo, $a);
check('accept: still no field changed', $t3['stage'] === $t['stage'] && $t3['owner'] === $t['owner'] && $t3['priority'] === $t['priority']);
check('applies: never again once accepted', !TeamRunner::applies($pdo, 'billing-check', $t3));
try { TeamRunner::undo($pdo, (int) $r['id'], $who); check('undo of a proposal is refused', false); } catch (RuntimeException $x) { check('undo of a proposal is refused', true); }

$d = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: refund record ' . uniqid(), 'a refund on order_refund_requests', 'tests', $who, 0); $made[] = $d;
TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'billing-check', $role);
$rd = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($rd['id'] ?? 0), $who);
check('applies: never again once dismissed', !TeamRunner::applies($pdo, 'billing-check', GaugeTasks::task($pdo, $d)));

// a person's ticket is never worked
$h = GaugeTasks::add($pdo, 'area:fin-test', 'Finance test: held ' . uniqid(), 'app/lib/Billing.php', 'tests', $who, 0); $made[] = $h;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $h]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $h)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$h]);

check('no money moved: ledger, charges, refunds and orders unchanged', [$count('order_ledger'), $count('subscription_charges'), $count('order_refund_requests'), $count('orders')] === $moneyBefore);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'finance-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Finance, Tax & Billing Ops agent do to my ticket?
When a Work ticket at Planning or Building touches money (billing, orders, subscriptions, refunds, QuickBooks, Stripe or Square, or it sits in the Accounting lane), the Finance, Tax & Billing Ops agent suggests three checks once: tax (a sample order's tax and total before and after), sandbox isolation (nothing reaches a real payment service from staging) and billing accuracy (the ledger still adds up, no double charge, a refund stays a record until Jason's OK). It only reads: it never charges, refunds or moves money, never edits your words and never takes a ticket someone has. Accept keeps the checks in the ticket's History for you to work through; Dismiss changes nothing, and it won't suggest them again on that ticket. It costs nothing and calls no outside service.

## release.json
```json
{
  "ticket": "Agent online 36 (wave 4): Finance, Tax & Billing Ops (19), step billing-check",
  "title": "Finance, Tax & Billing Ops proposes a money ticket's tax, sandbox and billing checks",
  "why": "Row 36 of team-agents-rules.md, already in TeamRunner's rules (STEPS, STEP_AT, STEP_COST_MICROS) under the Founder's one approval; this release adds only the step's code and names it in BUILT, so the fingerprint stays.",
  "changes": [
    {"what": "billing-check named in BUILT", "where": "app/lib/TeamRunner.php: BUILT"},
    {"what": "applies(): a Work ticket at Planning or Building that touches money, once per ticket", "where": "app/lib/TeamRunner.php: applies"},
    {"what": "run(): proposes the tax, sandbox-isolation and billing-accuracy checks; logged through self::log, no Undo needed (a proposal)", "where": "app/lib/TeamRunner.php: run"},
    {"what": "billingChecks, billingChecksFrom, billingProposed: the step's rule in code, reading only", "where": "app/lib/TeamRunner.php: after sequenceFrom"},
    {"what": "accept(): the checks go to the ticket's History as the accepting person's; nothing else changes", "where": "app/lib/TeamRunner.php: accept"},
    {"what": "Database test of the step on staging", "where": "tools/team-tests/team-finance-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "Nothing in ruleData() changes. $0: our own records only, no outside service, no paid AI. Proposes at every ceiling; a person accepts. No migration, no new SQL UPDATE or DELETE. The finance role's Staff level (no department) and its Works words are set by the session. DRAFT: not run or tested."
}
```

## Not verified
- Not run: the test, php -l, the zip check and the fingerprint comparison are for the session.
- Access::canAs from the CLI test with a hand-built role row is assumed to work as it does in the runner.
- New tickets from GaugeTasks::add are assumed to start at Work · Planning.
- Accepted checks go to the logbook only; no GaugeTasks step writer is called, since none is seen in the attached files.
- ControlLog line length (cut at 380) is assumed to fit control_log.what.