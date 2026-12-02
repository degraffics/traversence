Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'triage-accounting'];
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
        // the Accounting Manager's triage (row 35): a Work ticket in the Accounting lane at Planning or Building, triaged once
        // (open, accepted or dismissed: never proposed again), never a Founder ruling (a Resolution ticket is not a Work ticket)
        if ($step === 'triage-accounting') return $tk === 'work' && in_array($sg, ['planning', 'building'], true)
            && ($t['cleared_at'] ?? null) === null && ($t['undone_at'] ?? null) === null
            && !self::proposedBefore($pdo, (int) $t['id'], 'triage-accounting') && self::triageAccountingFor($pdo, $t) !== null;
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
            if ($step === 'triage-accounting') {   // row 35: proposes at every ceiling, whatever mode() says; it writes nothing on the ticket and moves no money
                $tr = self::triageAccountingFor($pdo, $t); if (!$tr) return '';
                return self::log($pdo, $role, $id, $step, 'its words and what it names' . self::laneSeen($pdo, $t),
                    'Proposed a triage: Tier ' . $tr['tier'] . ($tr['territory'] !== '' ? ', touches ' . $tr['territory'] : ($tr['flag'] !== '' ? ', words suggest ' . $tr['flag'] . ': a person checks' : ''))
                    . ($tr['refund'] ? '; a refund record prepared, waiting for Jason\'s OK (0178)' : ''), 'proposed', '', $tr,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### triageAccountingFor (added, after sequenceFrom)
```php
    /**
     * The Accounting Manager's triage of a ticket in its lane (row 35, decisions/0180 §5), from the ticket's own record, in code:
     * the proposal, or null when the ticket isn't in the Accounting lane (then nothing is proposed).
     */
    public static function triageAccountingFor(PDO $pdo, array $t): ?array
    {
        try { if (TeamRoster::lane($pdo, $t) !== 'accounting-manager') return null; } catch (Throwable $x) { return null; }
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        return self::triageAccountingFrom($text, TeamRoster::ticketTargets($t), (int) $t['id']);
    }
```

### triageAccountingFrom (added, after triageAccountingFor)
```php
    /**
     * triageAccountingFor's rule, without the database: its tier and territory (tier()), the checks a person records, and, when
     * it asks for money back, a refund record only. The record names the orders the ticket names and never an amount (a person
     * reads that from the order); it runs only with Jason's OK (decisions/0178). Nothing here pays, charges or moves money.
     */
    public static function triageAccountingFrom(string $text, array $targets, int $id): array
    {
        [$tier, $b, $flag] = self::tier($text, $targets);
        $checks = ['Tier ' . $tier . ' (decisions/0180 §1)'];
        if ($b !== '') $checks[] = 'It touches ' . (GaugeTasks::BOUNDARIES[$b] ?? $b) . ' by what it names: a Founder ruling (Tier 5) until the Tier 4 review arrives; the CFO\'s review when it does (0180 §4.1)';
        elseif ($flag !== '') $checks[] = 'Words suggest ' . (GaugeTasks::BOUNDARIES[$flag] ?? $flag) . ': a person checks what it touches';
        $checks[] = 'Reading only: nothing is charged, paid back or moved by this triage';
        $refund = null;
        if (preg_match('/\b(refund(s|ed|ing)?|money back|pay(ing)? back)\b/i', $text)) {
            preg_match_all('/\border\s*#?\s*(\d{1,10})\b/i', $text, $m);
            $orders = array_values(array_unique(array_map('intval', $m[1])));
            $refund = ['task' => $id, 'orders' => $orders, 'state' => 'prepared', 'needs' => 'Jason\'s OK (decisions/0178)',
                'says' => 'A refund record only: the amount is read by a person from ' . ($orders ? 'order #' . implode(', #', $orders) : 'the order') . '; it runs only with Jason\'s OK.'];
            $checks[] = 'A refund record is prepared; the refund runs only with Jason\'s OK (decisions/0178)';
        }
        return ['tier' => $tier, 'territory' => $b !== '' ? (string) (GaugeTasks::BOUNDARIES[$b] ?? $b) : '', 'flag' => $flag !== '' ? (string) (GaugeTasks::BOUNDARIES[$flag] ?? $flag) : '', 'checks' => $checks, 'refund' => $refund];
    }
```

### proposedBefore (added, after dismissedBefore)
```php
    /** Has this step ever proposed on this ticket (open, accepted or dismissed)? A one-time step proposes once. */
    private static function proposedBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }   // unreadable: propose nothing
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
        if ($r['step'] === 'triage-accounting') {   // the triage, and any refund record, go to the logbook as the accepting person's; no field of the ticket is written, no money moves
            $tid = (int) $r['task_id']; $t = GaugeTasks::task($pdo, $tid);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to triage.');
            // assumption: control_log.what holds at least 500 characters (ControlLog's column isn't in the attached files)
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $tid . ' triage accepted (run #' . $rid . ', the Accounting Manager\'s proposal): ' . implode('; ', array_map('strval', (array) ($p['checks'] ?? []))), 0, 500), $who, '', $tz);
            $rf = (array) ($p['refund'] ?? []);
            if ($rf) ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $tid . ' refund record prepared (run #' . $rid . ')' . (!empty($rf['orders']) ? ' for order #' . implode(', #', array_map('intval', (array) $rf['orders'])) : '') . ': it runs only with Jason\'s OK (decisions/0178); nothing was paid back', 0, 500), $who, '', $tz);
            $settle();
            return 'Accepted: the triage is in the logbook' . ($rf ? ', with a refund record waiting for Jason\'s OK (0178). Nothing was paid back.' : '.');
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
// tools/team-tests/team-accounting-db.php — the Accounting Manager's triage-accounting step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:acct-test, runs the step as a fixture role, accepts its proposal, and withdraws the
// tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-accounting-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, byte for byte as row 35 (no database needed)
check('rule: role, action and default as row 35', TeamRunner::STEPS['triage-accounting'][0] === 'accounting-manager'
    && TeamRunner::STEPS['triage-accounting'][2] === 'team.triage-accounting' && TeamRunner::STEPS['triage-accounting'][3] === ['min' => 'manager', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['triage-accounting'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['triage-accounting'] === 0);
check('built: named in BUILT', TeamRunner::built('triage-accounting'));
$pure = TeamRunner::triageAccountingFrom('Refund for order #123: charged twice', [], 9);
check('pure: a refund record, prepared, names order 123', ($pure['refund']['state'] ?? '') === 'prepared' && ($pure['refund']['orders'] ?? []) === [123]);
check('pure: the record names no amount', !array_key_exists('amount', (array) $pure['refund']));
check('pure: no refund words, no refund record', TeamRunner::triageAccountingFrom('The plans page label is wrong', [], 9)['refund'] === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'acct-tests'; $made = [];

// a ticket in the Accounting lane (its path /user/billing routes there, TeamRoster::LANE_ROUTES)
$a = GaugeTasks::add($pdo, 'area:acct-test', 'Acct test ' . uniqid() . ': refund for order #123, charged twice on /user/billing', 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
check('lane: the fixture is in the Accounting lane', TeamRoster::lane($pdo, $ta) === 'accounting-manager');
check('applies: an Accounting lane Work ticket', TeamRunner::applies($pdo, 'triage-accounting', $ta));

// a ticket in another lane: nothing
$o = GaugeTasks::add($pdo, 'area:acct-test', 'Acct test other ' . uniqid() . ' on /admin/config', 'test', 'tests', $who, 0); $made[] = $o;
check('applies: not on another lane\'s ticket', !TeamRunner::applies($pdo, 'triage-accounting', GaugeTasks::task($pdo, $o)));
check('triage: null outside the lane', TeamRunner::triageAccountingFor($pdo, GaugeTasks::task($pdo, $o)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a run as a fixture role (the real role's level is set by the session; Access::canAs decides)
$role = ['id' => 0, 'slug' => 'accounting-manager', 'name' => 'Accounting Manager', 'status' => 'active', 'kind' => 'manager', 'acts_level' => 'manager', 'acts_dept' => '', 'reports_to' => ''];
$before = GaugeTasks::task($pdo, $a);
$line = TeamRunner::run($pdo, $before, 'triage-accounting', $role);
$r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
if (($r['state'] ?? '') === 'refused') {
    echo 'SKIP: the run was refused by Permissions (' . ($r['why'] ?? '') . "): the rest needs team.triage-accounting for Manager\n";
} else {
    check('run: a proposal, never done', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'triage-accounting');
    $p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
    check('run: proposal carries a prepared refund record for order 123', ($p['refund']['orders'] ?? []) === [123] && str_contains((string) ($p['refund']['needs'] ?? ''), 'Jason'));
    check('run: words suggest money, a person checks', ($p['flag'] ?? '') !== '' || ($p['territory'] ?? '') !== '');
    check('run: costs nothing', (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $a);
    check('run: the ticket\'s words and owner untouched', $after['what'] === $before['what'] && (string) $after['owner'] === '' && $after['stage'] === $before['stage']);
    check('applies: not again while proposed', !TeamRunner::applies($pdo, 'triage-accounting', $after));
    $threw = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $threw = true; }
    check('undo: a proposal has nothing to undo', $threw);
    $msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
    check('accept: says the refund waits for Jason and nothing was paid back', str_contains($msg, 'Jason') && str_contains($msg, 'Nothing was paid back'));
    $acc = GaugeTasks::task($pdo, $a);
    check('accept: the ticket\'s words untouched', $acc['what'] === $before['what'] && (string) $acc['owner'] === '');
    check('accept: settled', (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null);
    $threw = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $threw = true; }
    check('accept: a second Accept is refused', $threw);
    check('applies: never proposes twice on one ticket', !TeamRunner::applies($pdo, 'triage-accounting', $acc));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'acct-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Accounting Manager agent do with a billing or refund ticket?
When a Work ticket lands in the Accounting lane (billing, plans, payments, refunds), the Accounting Manager agent reads only the ticket's own words and what it names, and leaves a suggested triage on it: its tier, whether it touches money, and the checks a person records. If the ticket asks for money back, the suggestion includes a refund record that names the order or orders. It never includes an amount: you read that from the order. Nothing changes until you press Accept. Accepting writes the triage, and any refund record, to the logbook under your name. It never changes the ticket's words, never takes a ticket someone already has, and never pays, charges or refunds anything. A refund still runs only with Jason's OK (decisions/0178). Dismiss leaves everything as it was. It suggests once per ticket and costs nothing.

## release.json
```json
{
  "ticket": "Agent online 35 (wave 4): Accounting Manager (10), triage-accounting",
  "title": "Accounting Manager: triage-accounting step (proposes only)",
  "why": "Row 35 of team-agents-rules.md: proposes a triage for an Accounting lane ticket and prepares a refund record only; a refund runs with Jason's OK (0178). Its rule entry is already live and approved, so this release adds only the step's code and names it in BUILT. The fingerprint stays the same.",
  "changes": [
    {"what": "BUILT names triage-accounting", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "applies(): a Work ticket at Planning or Building in the Accounting lane, triaged once", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "run(): logs a proposal (tier, territory or word flag, checks, refund record without an amount); writes nothing to the ticket", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "accept(): records the triage and refund record in the logbook as the accepting person's; no ticket field is written, no money moves", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "triageAccountingFor, triageAccountingFrom, proposedBefore added", "where": "app/lib/TeamRunner.php"},
    {"what": "Database test, staging only", "where": "tools/team-tests/team-accounting-db.php"},
    {"what": "FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run. ruleData() is unchanged. $0, with no outside service and no paid AI. No migration, and no new UPDATE or DELETE. undo() is unchanged: the step only proposes. The role needs its Manager level (set by the session) before the step runs."
}
```

## Not verified
- None of this was run or zip-checked. The fingerprint is expected unchanged, but nobody has compared it.
- That GaugeTasks::add's default stage is Planning, and that GaugeTasks::task returns cleared_at, undone_at and lane.
- That control_log.what holds 500 characters (marked as an assumption in accept()).
- That Access::canAs allows the fixture Manager role for team.triage-accounting with no department.
- That GaugeTasks::BOUNDARIES has a 'money' key (the code falls back to the key if not).