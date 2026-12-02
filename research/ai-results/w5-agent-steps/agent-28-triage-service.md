Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'triage-service'];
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
        // the Customer Service Manager's triage (team-agents-rules.md row 28): a Work ticket at Planning, in its lane or an advocate's,
        // triaged once (open, accepted or dismissed: never asked again); never a Resolution (a Founder ruling)
        if ($step === 'triage-service') return $tk === 'work' && $sg === 'planning' && !self::triagedBefore($pdo, (int) $t['id'], 'triage-service') && self::triageServiceFor($pdo, $t) !== null;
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
            if ($step === 'triage-service') {   // proposes at every ceiling (STEP_AT); code only (not in STEP_AI); it never takes the ticket or writes on it
                $s = self::triageServiceFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its words, the screens and files it names' . self::laneSeen($pdo, $t), 'Proposed a triage: ' . self::triageServiceLine($pdo, $s), 'proposed', '', $s,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### triageServiceFor (added, after sequenceFrom)
```php
    /**
     * The Customer Service Manager's triage (role 9, decisions/0180 §5: the Customer Service lane, members and businesses), in code
     * from the ticket's own record: its tier and territory (tier()), who it's for, its lane, and for an advocate's experience
     * ticket the screens it names and the lane those screens belong to. Null when code doesn't settle it (STEP_AI: code only, so
     * nothing is proposed: no silent guesswork). Reading only: it writes nothing.
     */
    public static function triageServiceFor(PDO $pdo, array $t): ?array
    {
        try { $lane = TeamRoster::lane($pdo, $t); $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) { return null; }
        $adv = self::advocateOf($pdo, $t);
        if ($lane !== 'customer-service-manager' && $adv === '') return null;
        $words = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? '')]);
        [$tier, $b, $flag] = self::tier($words, $tg);
        $screens = [];
        foreach ($tg as $x) if (str_starts_with((string) $x, 'path:') && !str_starts_with((string) $x, 'path:/api/')) $screens[] = substr((string) $x, 5);
        $screens = array_values(array_unique($screens));
        if ($adv !== '' && !$screens) return null;   // an experience ticket naming no screen: code can't route it
        $to = $adv !== '' ? TeamRoster::laneOf(array_map(fn ($s) => 'path:' . $s, $screens), $words) : $lane;
        $all = implode(' ', $screens) . ' ' . $words;
        $mem = (bool) preg_match('#(/user/|\bmembers?\b)#i', $all);
        $biz = (bool) preg_match('#(/business|/claim|/storefront|/market|/admin/clients|\bbusiness(es)?\b)#i', $all);
        $for = $mem && $biz ? 'members and businesses' : ($mem ? 'members' : ($biz ? 'businesses' : 'not named'));
        $checks = [];
        if ($tier === 5) $checks[] = 'it waits for a Founder ruling (Tier 5): it touches ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$b] ?? $b));
        if ($flag !== '') $checks[] = 'a person checks: its words suggest ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$flag] ?? $flag));
        if ($b === 'money' || $flag === 'money') $checks[] = 'an order or payment is read only: nothing here moves money';
        if ($tier === 1) $checks[] = 'the FAQ and the 390px phone look';
        if ($adv !== '') $checks[] = 'its screens looked at as ' . $adv . ' saw them: ' . implode(', ', array_slice($screens, 0, 5));
        if ($to !== $lane) $checks[] = 'its screens are ' . TeamRoster::laneName($pdo, $to) . '\'s lane: a hand-off is a person\'s (Tier 3)';
        return ['tier' => $tier, 'territory' => $b, 'flag' => $flag, 'for' => $for, 'lane' => $lane, 'to_lane' => $to, 'advocate' => $adv, 'screens' => array_slice($screens, 0, 10), 'checks' => $checks];
    }
```

### triageServiceLine (added, after triageServiceFor)
```php
    /** A triage in one plain line, for its run and the logbook. */
    private static function triageServiceLine(PDO $pdo, array $s): string
    {
        $line = 'Tier ' . (int) ($s['tier'] ?? 2) . ' · for ' . (string) ($s['for'] ?? 'not named') . ' · ' . TeamRoster::laneName($pdo, (string) ($s['to_lane'] ?? $s['lane'] ?? ''));
        if (!empty($s['checks'])) $line .= ' · ' . implode('; ', (array) $s['checks']);
        return mb_substr($line, 0, 380);
    }
```

### advocateOf (added, after triageServiceLine)
```php
    /**
     * The advocate whose experience ticket this is, or ''.
     * ASSUMPTION (not in the attached files): an advocate's audit names the advocate in the ticket's source, by its name or slug as
     * TeamRoster holds it. If the advocates' tickets mark themselves another way, this is the one place that changes.
     */
    private static function advocateOf(PDO $pdo, array $t): string
    {
        $src = (string) ($t['source'] ?? ''); if (trim($src) === '') return '';
        foreach (TeamRoster::all($pdo) as $r) {
            if ($r['kind'] !== 'advocate') continue;
            foreach ([(string) $r['name'], (string) $r['slug']] as $n) if ($n !== '' && preg_match('/\b' . preg_quote($n, '/') . '\b/i', $src)) return (string) $r['name'];
        }
        return '';
    }
```

### triagedBefore (added, after dismissedBefore)
```php
    /** Has this step proposed on this ticket before (open, accepted or dismissed)? A triage is asked once. */
    private static function triagedBefore(PDO $pdo, int $task, string $step): bool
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
        if ($r['step'] === 'triage-service') {   // the triage goes on the ticket's History as the person's; its words, owner, priority and lane stay as they are
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' triage accepted (run #' . $rid . ', system · Customer Service Manager): ' . self::triageServiceLine($pdo, $p), $who, '', $tz);
            $settle();
            $now = TeamRoster::lane($pdo, $t); $to = (string) ($p['to_lane'] ?? '');
            return 'Accepted: the triage is in the ticket\'s History; nothing on the ticket changed.'
                . ($to !== '' && $to !== $now ? ' Its screens are ' . TeamRoster::laneName($pdo, $to) . '\'s lane. ' . TeamRoster::mayHandOff($pdo, $now, '')[1] : '');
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
// tools/team-tests/team-cs-db.php — the Customer Service Manager's triage-service step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cs-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cs-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

if (!Staging::here()) { echo "SKIP: staging only (this is not staging)\nALL PASS\n"; exit(0); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cs-tests'; $made = [];
$same = fn (array $a, array $b) => array_intersect_key($a, array_flip(['what', 'why', 'goal', 'owner', 'priority', 'stage', 'lane']))
    == array_intersect_key($b, array_flip(['what', 'why', 'goal', 'owner', 'priority', 'stage', 'lane']));

// its rule, as team-agents-rules.md row 28 has it (nothing in ruleData changes)
$r = TeamRunner::STEPS['triage-service'];
check('rule: the Customer Service Manager, team.triage-service, Manager with no department', $r[0] === 'customer-service-manager' && $r[2] === 'team.triage-service' && $r[3] === ['min' => 'manager', 'depts' => []]);
check('rule: proposes at every ceiling', count(TeamRunner::STEP_AT['triage-service']) === 4 && array_values(array_unique(TeamRunner::STEP_AT['triage-service'])) === ['propose']);
check('rule: $0, code only, the agents\' API off', TeamRunner::STEP_COST_MICROS['triage-service'] === 0 && !isset(TeamRunner::STEP_AI['triage-service']) && TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('triage-service'));
check('the role lists it as built, not planned', in_array('triage-service', TeamRoster::steps('customer-service-manager'), true) && !in_array('triage-service', TeamRoster::planned('customer-service-manager'), true));

// a member's order ticket: the Customer Service lane, Tier 5 by what it touches (money), read only
$a = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: a member can\'t see an order on /user/orders.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
check('lane: Customer Service', TeamRoster::lane($pdo, $ta) === 'customer-service-manager');
$s = TeamRunner::triageServiceFor($pdo, $ta);
check('triage: Tier 5, money, by what it touches', ($s['tier'] ?? 0) === 5 && ($s['territory'] ?? '') === 'money');
check('triage: for members', ($s['for'] ?? '') === 'members');
check('triage: says nothing moves money', str_contains(implode(' ', $s['checks'] ?? []), 'nothing here moves money'));
check('applies: at Planning, unowned', TeamRunner::applies($pdo, 'triage-service', $ta));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// another lane's ticket, not an advocate's: no work
$b = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: the switches page /admin/config/switches ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('another lane: no triage', TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $b)) === null && !TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $b)));

// an advocate's experience ticket: routed by its screens (source naming the advocate: the assumption in advocateOf)
$adv = null; foreach (TeamRoster::all($pdo) as $x) if ($x['kind'] === 'advocate') { $adv = $x; break; }
if (!$adv) echo "SKIP: no advocate on the Team here\n";
else {
    $c = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: the claim screen /claim/start.php lost my place ' . uniqid(), 'test', $adv['name'] . ' (experience audit)', $who, 0); $made[] = $c;
    $sc = TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $c));
    check('advocate: named', ($sc['advocate'] ?? '') === (string) $adv['name']);
    check('advocate: its screen routes to the Sales lane', ($sc['to_lane'] ?? '') === 'sales-director' && in_array('/claim/start.php', $sc['screens'] ?? [], true));
    check('advocate: applies outside the Customer Service lane', TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $c)));
    $d = GaugeTasks::add($pdo, 'area:cs-test', 'CS test: it felt slow ' . uniqid(), 'test', $adv['name'] . ' (experience audit)', $who, 0); $made[] = $d;
    check('advocate: no screen named, nothing guessed', TeamRunner::triageServiceFor($pdo, GaugeTasks::task($pdo, $d)) === null);
}

// a run proposes (or is refused for its permissions) and never writes on the ticket; Accept records only
$role = TeamRoster::bySlug($pdo, 'customer-service-manager');
if (!$role) echo "SKIP: no customer-service-manager role here\n";
else {
    $before = GaugeTasks::task($pdo, $a);
    TeamRunner::run($pdo, $before, 'triage-service', $role);
    check('run: the ticket is unchanged', $same($before, GaugeTasks::task($pdo, $a)));
    $last = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, or refused for its permissions', in_array($last['state'] ?? '', ['proposed', 'refused'], true));
    if (($last['state'] ?? '') === 'proposed') {
        $p = json_decode((string) $last['proposal'], true) ?: [];
        check('run: no "route" key (never a session question)', !isset($p['route']) && (int) $last['cost_micros'] === 0);
        check('asked once: no second triage', !TeamRunner::applies($pdo, 'triage-service', GaugeTasks::task($pdo, $a)));
        $undo = false; try { TeamRunner::undo($pdo, (int) $last['id'], $who); } catch (RuntimeException $x) { $undo = true; }
        check('undo: a proposal is accepted or dismissed, not undone', $undo);
        TeamRunner::accept($pdo, (int) $last['id'], $who);
        check('accept: the ticket is unchanged', $same($before, GaugeTasks::task($pdo, $a)));
        check('accept: settled', TeamRunner::get($pdo, (int) $last['id'])['settled_at'] !== null);
    } else echo "SKIP: the role has no level here, so the run was refused\n";
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cs-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What is the Customer Service Manager's triage on a ticket, and what does Accept do?
On staging, the Customer Service Manager agent looks once at a new Work ticket at Planning in the Customer Service lane, or at an advocate's experience ticket, and suggests a triage: its tier and any high-risk territory it touches, whether it's for members or businesses, the checks it needs, and for an advocate's ticket the screens it names and which lane those screens belong to. It only suggests. It never takes the ticket, never changes its words, priority or lane, never moves money, and costs nothing. Accept puts the triage in the ticket's History under your name and changes nothing else. If its screens belong to another lane, a hand-off is still a person's press: that lane's manager, an executive above it, or the Founder. Dismiss leaves everything as it was, and the agent won't suggest a triage for that ticket again.

## release.json
```json
{
  "ticket": "Agent online 28 (wave 3): Customer Service Manager (9), triage-service",
  "title": "The Customer Service Manager's triage step (triage-service), proposals only",
  "why": "team-agents-rules.md row 28: proposes a triage for a ticket in the Customer Service lane (members and businesses) and routes an advocate's experience ticket for its screens, at every ceiling, $0. Its rule entries are already live and approved; this adds only its code and names it in BUILT, so the fingerprint stays.",
  "changes": [
    {"what": "triage-service named in BUILT", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "applies(): a Work ticket at Planning in the Customer Service lane or an advocate's, triaged once", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "run(): logs a proposal through self::log(); never takes or writes on the ticket", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "accept(): records the triage in the logbook as the accepting person's; ticket unchanged; a hand-off stays a person's", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "triageServiceFor, triageServiceLine, advocateOf, triagedBefore (read only)", "where": "app/lib/TeamRunner.php"},
    {"what": "Staging test of the step", "where": "tools/team-tests/team-cs-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "Draft. Nothing in ruleData() changed; no migration; no new UPDATE or DELETE in app code. undo() is unchanged: a proposal is accepted or dismissed. ASSUMPTION in advocateOf: an advocate's ticket names the advocate in its source. The role's Manager level and Works words are set by the session."
}
```

## Not verified
- Not run: neither the test nor php -l; the fingerprint is not re-checked against 6bb0fdf81313c33b….
- advocateOf assumes advocates' tickets name the advocate in `source`; how they actually mark themselves is unseen.
- Assumes GaugeTasks::add defaults to a Work ticket at Planning and that GaugeTasks::BOUNDARIES holds the territory names.
- The run and accept checks only run if customer-service-manager has its Manager level on staging.
- The test leaves its team_runs and logbook lines on staging. Its tickets are withdrawn.