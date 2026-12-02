Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'tier4-money'];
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
        if ($step === 'tier4-money') return $tk === 'work' && ($t['cleared_at'] ?? null) === null && ($t['undone_at'] ?? null) === null   // the CFO's money review: once a ticket
            && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-money') && self::moneyReview($pdo, $t) !== null;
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
            if ($step === 'tier4-money') {   // proposes at every ceiling (STEP_AT); reads only: never moves money, never takes the ticket, writes no person's words
                $m = self::moneyReview($pdo, $t); if (!$m) return '';
                $rul = $m['rulings'];
                $prc = $rul ? count($rul) . ' earlier Founder ruling' . (count($rul) === 1 ? '' : 's') . ' on money (' . implode(', ', array_map(fn ($r) => 'task #' . $r[0], $rul)) . '): a person checks whether one covers this edit'
                    : 'no earlier Founder ruling on money: if the review finds the question new, it goes to the Founder (Tier 5)';
                return self::log($pdo, $role, $id, $step, 'what it touches, its decisions and the Founder\'s earlier money rulings' . self::laneSeen($pdo, $t),
                    'Proposed: the Tier 4 money review (0180 §4.1); it touches ' . implode(', ', array_slice($m['touches'], 0, 4)) . '; Prior Ruling Check: ' . $prc, 'proposed', '',
                    ['review' => 'money', 'touches' => $m['touches'], 'adrs' => $m['adrs'], 'rulings' => array_map(fn ($r) => $r[0], $rul), 'prior' => $prc],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### moneyReview (added, after sequenceFrom)
```php
    /**
     * The CFO's Tier 4 money review (decisions/0180 §4.1; role 4): what a Work ticket's own record names that touches the money
     * territory (TERRITORIES['money'], by what it touches, never by words alone, as tier() rules), the decisions attached, and
     * the Prior Ruling Check. Reading only: it never moves money and calls no outside service ($0). null when nothing touches money.
     */
    public static function moneyReview(PDO $pdo, array $t): ?array
    {
        $id = (int) $t['id']; $more = (string) ($t['in_scope'] ?? '');
        try { foreach (GaugeTasks::steps($pdo, $id) as $s) $more .= "\n" . $s['see'] . ' ' . $s['do_what']; } catch (Throwable $x) {}
        $tg = TeamRoster::ticketTargets($t);
        if (trim($more) !== '') $tg = array_merge($tg, TeamRoster::ticketTargets(['what' => $more]));
        $hit = array_values(array_unique(array_filter($tg, fn ($x) => self::touches([$x]) === 'money')));
        if (!$hit) return null;
        $adrs = []; try { foreach (GaugeTasks::adrs($pdo, $id) as $a) if ($a['adr'] !== 'none') $adrs[] = (string) $a['adr']; } catch (Throwable $x) {}
        return ['touches' => $hit, 'adrs' => $adrs, 'rulings' => self::priorRulings($pdo, $id)];
    }
```

### priorRulings (added, after moneyReview)
```php
    /**
     * The Prior Ruling Check (decisions/0180 §4): the Founder's earlier rulings in the money territory, newest first, at most 5:
     * [[task id, what]]. ASSUMPTION (not seen in the attached code): a Resolution ticket whose state is 'done' holds a Founder
     * ruling, and its brief's 'boundary' (GaugeTasks::brief, as briefDraft reads it) names its territory. The session checks both.
     */
    public static function priorRulings(PDO $pdo, int $except = 0): array
    {
        $out = [];
        try {
            $st = $pdo->prepare("SELECT id, what FROM control_gauge_tasks WHERE ticket = 'resolution' AND state = 'done' AND undone_at IS NULL AND id <> ? ORDER BY id DESC LIMIT 200");
            $st->execute([$except]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $b = GaugeTasks::brief($pdo, (int) $r['id']) ?? [];
                if ((string) ($b['boundary'] ?? '') === 'money') $out[] = [(int) $r['id'], mb_substr((string) $r['what'], 0, 120)];
                if (count($out) >= 5) break;
            }
        } catch (Throwable $x) {}
        return $out;
    }
```

### proposedBefore (added, after dismissedBefore)
```php
    /** Has this step proposed on this ticket before (open, accepted or dismissed)? One review a ticket; unreadable counts as yes (no repeats). */
    private static function proposedBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }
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
        if ($r['step'] === 'tier4-money') {   // the review is recorded as the accepting person's, in the logbook: no field written, no money moved
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' Tier 4 money review accepted (run #' . $rid . ', the CFO\'s proposal): touches ' . mb_substr(implode(', ', (array) ($p['touches'] ?? [])), 0, 200) . '; Prior Ruling Check: ' . mb_substr((string) ($p['prior'] ?? ''), 0, 200), $who, '', $tz);
            $settle();
            return 'Accepted: the money review is in the logbook with its Prior Ruling Check. Nothing about money moved.';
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
// tools/team-tests/team-cfo-db.php — the CFO's tier4-money step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cfo-test, proposes and accepts one review, and withdraws the tickets at the end.
// It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cfo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (team-agents-rules.md row 34)
$s = TeamRunner::STEPS['tier4-money'] ?? [];
check('rule: role cfo, action team.tier4-money, Executive with no department', ($s[0] ?? '') === 'cfo' && ($s[2] ?? '') === 'team.tier4-money' && ($s[3] ?? null) === ['min' => 'executive', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['tier4-money'] ?? [])) === ['propose']);
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['tier4-money'] ?? -1) === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['tier4-money']) && TeamRunner::route('tier4-money', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-money'));

if (!Staging::here()) { echo "SKIP: database checks are staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cfo-tests'; $made = [];
$ledger = function () use ($pdo) { try { return (int) $pdo->query('SELECT COUNT(*) FROM order_ledger')->fetchColumn(); } catch (Throwable $x) { return -1; } };
$before = $ledger();

// a ticket that touches money by what it names
$m = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: change the receipt on /order.php ' . uniqid(), 'Edits app/lib/Billing.php too', 'tests', $who, 0); $made[] = $m;
$r = TeamRunner::moneyReview($pdo, GaugeTasks::task($pdo, $m));
check('review: found by what it touches', $r !== null && (in_array('path:/order.php', $r['touches'], true) || in_array('lib:Billing', $r['touches'], true)));
check('review: the Prior Ruling Check is a list', is_array($r['rulings'] ?? null));
check('applies: a money Work ticket', TeamRunner::applies($pdo, 'tier4-money', GaugeTasks::task($pdo, $m)));

// words alone never make it money; a ticket with no money target gets nothing
$w = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: refund wording on the FAQ ' . uniqid(), 'words only', 'tests', $who, 0); $made[] = $w;
check('review: words alone are not money', TeamRunner::moneyReview($pdo, GaugeTasks::task($pdo, $w)) === null);
check('applies: not on a ticket without money', !TeamRunner::applies($pdo, 'tier4-money', GaugeTasks::task($pdo, $w)));

// a person's ticket is never worked (pick's mayWork)
$p = GaugeTasks::add($pdo, 'area:cfo-test', 'CFO test: person has it, /order.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $p;
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $p]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $p)));

// run as the CFO (a test role row in memory, Executive · no department): it proposes, changes nothing
$role = ['slug' => 'cfo', 'name' => 'Chief Financial Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => '', 'reports_to' => ''];
$t0 = GaugeTasks::task($pdo, $m);
$line = TeamRunner::run($pdo, $t0, 'tier4-money', $role);
$run = TeamRunner::runs($pdo, $m, 1)[0] ?? [];
check('run: proposed, not done', ($run['step'] ?? '') === 'tier4-money' && ($run['state'] ?? '') === 'proposed');
check('run: says the Prior Ruling Check', str_contains((string) ($run['did'] ?? ''), 'Prior Ruling Check'));
check('run: no Undo data (it only proposes)', ($run['undo_data'] ?? null) === null);
$t1 = GaugeTasks::task($pdo, $m);
check('run: the ticket\'s owner, words and priority unchanged', $t1['owner'] === $t0['owner'] && $t1['what'] === $t0['what'] && $t1['why'] === $t0['why'] && $t1['priority'] === $t0['priority']);
check('run: costs nothing', (int) ($run['cost_micros'] ?? 1) === 0);
check('applies: once a ticket', !TeamRunner::applies($pdo, 'tier4-money', $t1));

// undo is refused on a proposal; accept settles it and moves no money
$refused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $refused = true; }
check('undo: a proposal is refused', $refused);
$msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
$after = TeamRunner::get($pdo, (int) $run['id']);
check('accept: settled by the person', str_starts_with($msg, 'Accepted') && $after['settled_at'] !== null && $after['settled_by'] === $who);
$again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second accept is refused', $again);
$t2 = GaugeTasks::task($pdo, $m);
check('accept: the ticket\'s words unchanged', $t2['what'] === $t0['what'] && $t2['why'] === $t0['why'] && $t2['owner'] === $t0['owner']);
check('money: order_ledger unchanged', $ledger() === $before);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cfo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Chief Financial Officer's agent do on a ticket that touches money?
When a Work ticket names something in the money area, such as an order or payment page, a billing library or a payment service, the Chief Financial Officer's agent suggests a Tier 4 money review (decisions/0180 §4.1). It is judged by what the ticket touches, never by words alone. The suggestion lists what the ticket touches and the decisions attached. It also runs the Prior Ruling Check: it names the Founder's earlier rulings on money, and if there are none, it says a new question goes to the Founder. It suggests once per ticket and changes nothing. When you press Accept, the review goes into the logbook under your name. Dismiss leaves everything as it was. It never moves money, never edits anyone's words, never takes a ticket a person has, and costs nothing. It works only once the role has its permissions.

## release.json
```json
{
  "ticket": "Agent online 34 (wave 4): Chief Financial Officer (4), step tier4-money",
  "title": "The CFO's Tier 4 money review (tier4-money), proposals only",
  "why": "Row 34 of team-agents-rules.md, already in the approved rules (STEPS, STEP_AT, STEP_COST_MICROS): this adds the step's code and names it in BUILT, so the decision tree's fingerprint stays and the Founder's approval stands.",
  "changes": [
    {"what": "BUILT names tier4-money", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): a Work ticket whose own record touches the money territory, once per ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): proposes the money review with the Prior Ruling Check; reads only, $0", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): records the accepted review in the logbook as the person's; writes no field, moves no money", "where": "app/lib/TeamRunner.php"},
    {"what": "added moneyReview(), priorRulings(), proposedBefore()", "where": "app/lib/TeamRunner.php"},
    {"what": "test", "where": "tools/team-tests/team-cfo-db.php"}
  ],
  "notes": "ruleData() is unchanged byte for byte. There is no migration and no new UPDATE or DELETE. undo() is unchanged: a proposal is refused there, as before. The role's level (Executive, no department) and its Works words are set by the session."
}
```

## Not verified
- None of this has been run: not php -l, not the test, not the zip check. The fingerprint still needs checking against #346.
- The assumption in priorRulings is unconfirmed: a 'done' Resolution ticket is taken to hold a ruling, with its territory in brief['boundary'].
- The run test writes one team_runs row and one logbook line on staging.
- ticketTargets catches paths and lib files, not table names, so a ticket naming only a money table is missed.
- The CFO's Permissions level must be set before pick() gives it work.