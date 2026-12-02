Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'policy'];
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
        // the Operations & Policy Director (role 16): a Work ticket at Planning or Building with no accepted policy, no open one, none dismissed
        if ($step === 'policy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !self::setting($pdo, 'policy:' . (int) $t['id'])
            && !self::openProposal($pdo, (int) $t['id'], 'policy') && !self::dismissedBefore($pdo, (int) $t['id'], 'policy', 0) && self::policyFor($pdo, $t) !== null;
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
            if ($step === 'policy') {   // code settles it (STEP_AI lists no order for it: code only); it proposes at every ceiling, never acts
                $p = self::policyFor($pdo, $t); if (!$p) return '';
                return self::log($pdo, $role, $id, $step, 'its lane, tier, gate and priority (the routing policy)', 'Proposed: ' . $p['procedure'] . '; time limit: ' . $p['limit'], 'proposed', '', $p,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### policyFor (added, after sequenceFrom)
```php
    /**
     * The operating procedure and time limit the routing policy sets for a Work ticket (the Operations & Policy Director's policy
     * step, role 16): its lane (TeamRoster::lane), its tier by what it names (tier), its gate to Building, and the idle limit
     * (STALL_DAYS, Priority 1 or 2 only). Read only: our own records, $0. null when it isn't an open Work ticket or can't be read.
     */
    public static function policyFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        try {
            $lane = TeamRoster::lane($pdo, $t); $laneName = TeamRoster::laneName($pdo, $lane);
            $targets = TeamRoster::ticketTargets($t); $missing = GaugeTasks::gate($pdo, $t);
        } catch (Throwable $x) { return null; }
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? '')]);
        return self::policyFrom($lane, $laneName, self::tier($text, $targets), (int) ($t['priority'] ?? 0), (string) ($t['stage'] ?? ''), $missing);
    }
```

### policyFrom (added, after policyFor)
```php
    /** policyFor's rule, without the database: [lane, tier, territory, procedure, limit]. */
    public static function policyFrom(string $lane, string $laneName, array $tier, int $priority, string $stage, array $missing): array
    {
        [$n, $b, $flag] = array_pad($tier, 3, '');
        $n = (int) $n; $b = (string) $b; $flag = (string) $flag;
        if ($n === 5) $how = 'Tier 5: it touches ' . lcfirst(GaugeTasks::BOUNDARIES[$b] ?? $b) . ' by what it names, so it waits for a Founder ruling (decisions/0180 §1, §3)';
        elseif ($flag !== '') $how = 'Tier 2: its words suggest ' . lcfirst(GaugeTasks::BOUNDARIES[$flag] ?? $flag) . ', so a person checks before Building';
        elseif ($n === 1) $how = 'Tier 1: a low-risk kind (wording, the FAQ, tests, layout)';
        else $how = 'Tier 2: worked within its lane';
        $proc = $laneName . '\'s lane (decisions/0180 §5) · ' . $how . ($stage === 'planning' && $missing ? ' · its gate to Building needs ' . implode(', ', $missing) : '');
        $limit = $priority >= 1 && $priority <= 2
            ? self::STALL_DAYS . ' days idle at a stage, then the Project Manager\'s stall step opens one Unstick ticket in its lane'
            : 'none yet: the ' . self::STALL_DAYS . '-day idle limit applies at Priority 1 or 2' . ($priority === 0 ? ' (it has no priority yet)' : '');
        return ['lane' => $lane, 'tier' => $n, 'territory' => $b !== '' ? $b : $flag, 'procedure' => mb_substr($proc, 0, 300), 'limit' => $limit];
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
        if ($r['step'] === 'policy') {   // recorded as the ticket's policy (team_settings "policy:<id>", as "front:<id>") and in its History; no person's words change
            $tid = (int) $r['task_id']; $t = GaugeTasks::task($pdo, $tid); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            if ($had = self::setting($pdo, 'policy:' . $tid)) { $settle(); return 'Accepted, and left as ' . $had['who'] . ' accepted it before: ' . $had['v'] . '.'; }
            $v = 'Tier ' . (int) ($p['tier'] ?? 0) . ' · ' . (string) ($p['lane'] ?? '') . ' · time limit: ' . (string) ($p['limit'] ?? '');
            self::put($pdo, 'policy:' . $tid, mb_substr($v, 0, 255), $who, $tz);
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . $tid . ' operating procedure accepted (run #' . $rid . ', the Operations & Policy Director): ' . (string) ($p['procedure'] ?? '') . '; time limit: ' . (string) ($p['limit'] ?? ''), 0, 600), $who, '', $tz);
            $settle();
            return 'Accepted: its operating procedure and time limit are recorded in its History.';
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
// tools/team-tests/team-policy-db.php — the Operations & Policy Director's policy step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:policy-test, reads what the step would propose, accepts and dismisses its own test
// proposals, and withdraws the tickets at the end. It never switches the runner, never touches the ceiling or the tree,
// and makes no outside call or payment. Run on staging: php tools/team-tests/team-policy-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rule entries, as the Founder's list has them (nothing here may differ)
check('rule: role ops-policy, action team.policy, default Staff, no department',
    TeamRunner::STEPS['policy'][0] === 'ops-policy' && TeamRunner::STEPS['policy'][2] === 'team.policy' && TeamRunner::STEPS['policy'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['policy'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['policy'] === 0);
check('rule: code only (no STEP_AI entry), routes to code', !isset(TeamRunner::STEP_AI['policy']) && TeamRunner::route('policy', true) === 'code');
check('built: named in BUILT', TeamRunner::built('policy'));

// the rule without the database
$p = TeamRunner::policyFrom('accounting-manager', 'Accounting Manager', TeamRunner::tier('fix the order page', ['path:/order.php']), 1, 'planning', ['a goal']);
check('policyFrom: a money page is Tier 5, waits for a Founder ruling', $p['tier'] === 5 && $p['territory'] === 'money' && str_contains($p['procedure'], 'Founder ruling'));
check('policyFrom: names its gate at Planning', str_contains($p['procedure'], 'a goal'));
check('policyFrom: Priority 1 gets the ' . TeamRunner::STALL_DAYS . '-day limit', str_starts_with($p['limit'], TeamRunner::STALL_DAYS . ' days idle'));
$q = TeamRunner::policyFrom('editorial-director', 'Editorial Director', TeamRunner::tier('fix a typo in the FAQ'), 0, 'building', []);
check('policyFrom: wording is Tier 1', $q['tier'] === 1);
check('policyFrom: no priority, no limit yet', str_starts_with($q['limit'], 'none yet'));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'policy-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:policy-test', 'Policy test ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
GaugeTasks::edit($pdo, $a, ['priority' => '1'], $who);
$t = GaugeTasks::task($pdo, $a);
$pa = TeamRunner::policyFor($pdo, $t);
check('policyFor: reads a lane and a limit', $pa !== null && $pa['lane'] !== '' && str_contains($pa['limit'], TeamRunner::STALL_DAYS . ' days'));
check('applies: an unowned Work ticket at Planning has work', TeamRunner::applies($pdo, 'policy', $t));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a proposal (written as log() would), then accepted by a person
$ins = $pdo->prepare("INSERT INTO team_runs (at, role, task_id, step, seen, did, state, proposal, undo_how, touches) VALUES (UTC_TIMESTAMP(), 'ops-policy', ?, 'policy', 'test', 'test', 'proposed', ?, 'A proposal changes nothing until a person accepts it', ?)");
$ins->execute([$a, json_encode($pa), 'task:' . $a]); $ra = (int) $pdo->lastInsertId();
check('applies: not while its proposal is open', !TeamRunner::applies($pdo, 'policy', GaugeTasks::task($pdo, $a)));
$undo = ''; try { TeamRunner::undo($pdo, $ra, $who); } catch (RuntimeException $x) { $undo = $x->getMessage(); }
check('undo: a proposal has none (Accept or Dismiss)', str_contains($undo, 'Accept or Dismiss'));
$before = GaugeTasks::task($pdo, $a);
$msg = TeamRunner::accept($pdo, $ra, $who);
check('accept: recorded', str_starts_with($msg, 'Accepted'));
$after = GaugeTasks::task($pdo, $a);
check('accept: no words or priority changed', $before['what'] === $after['what'] && $before['why'] === $after['why'] && (string) $before['goal'] === (string) $after['goal'] && (int) $before['priority'] === (int) $after['priority']);
check('applies: not once a policy is accepted', !TeamRunner::applies($pdo, 'policy', $after));
$again = ''; try { TeamRunner::accept($pdo, $ra, $who); } catch (RuntimeException $x) { $again = $x->getMessage(); }
check('accept: a second Accept is refused', $again !== '');

// a second ticket: dismissed, and never proposed again
$b = GaugeTasks::add($pdo, 'area:policy-test', 'Policy test dismissed ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$ins->execute([$b, json_encode(TeamRunner::policyFor($pdo, GaugeTasks::task($pdo, $b))), 'task:' . $b]); $rb = (int) $pdo->lastInsertId();
TeamRunner::dismiss($pdo, $rb, $who);
check('dismiss: never proposed again on that ticket', !TeamRunner::applies($pdo, 'policy', GaugeTasks::task($pdo, $b)));

// a Resolution ticket is never this step's
check('policyFor: never a Resolution ticket', TeamRunner::policyFor($pdo, ['ticket' => 'resolution'] + GaugeTasks::task($pdo, $b)) === null);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'policy-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What is the Operations & Policy Director's suggestion on my ticket?
On staging, the Operations & Policy Director (an agent, role 16) may suggest how an open Work ticket at Planning or Building is handled. Its suggestion says which lane owns the ticket, which tier it is by what it names, and what its gate to Building still needs. It also gives a time limit: a Priority 1 or 2 ticket idle 3 days at a stage gets an Unstick ticket from the Project Manager, and other tickets have no limit yet. The suggestion changes nothing on its own. If you press Accept, it is recorded in the ticket's History. It never changes your words, the ticket's priority or who has it. If you press Dismiss, nothing changes and it won't suggest one on that ticket again. It never works a ticket a person has, and it costs nothing: it reads only our own records.

## release.json
```json
{
  "ticket": "Agent online 03 (wave 1): Operations & Policy Director (16)",
  "title": "The Operations & Policy Director's policy step: proposes a ticket's operating procedure and time limit",
  "why": "Agent 03 on the Founder's approved list (handoffs/team-agents-rules.md, row 03). Its rule entries are already live in TeamRunner.php (release #346); this adds only the step's code and names it in BUILT, so ruleData() and the decision tree's fingerprint are unchanged.",
  "changes": [
    {"what": "BUILT names 'policy'", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): admits an open Work ticket at Planning or Building with no accepted, open or dismissed policy proposal", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): proposes the lane, tier, gate and idle limit through self::log(); never acts", "where": "app/lib/TeamRunner.php"},
    {"what": "policyFor() and policyFrom() added: the rule from TeamRoster::lane, tier() and STALL_DAYS, $0", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): records the accepted policy in team_settings 'policy:<id>' and the ticket's History; no person's words, priority or owner change", "where": "app/lib/TeamRunner.php"},
    {"what": "Test on staging", "where": "tools/team-tests/team-policy-db.php"}
  ],
  "notes": "No migration and no new SQL UPDATE or DELETE. It is a proposal only, so undo() is unchanged: a proposal is accepted or dismissed. The role's Works words and its Permissions level (Staff · Operations, under the Founder's ruling of 2026-11-28) are set by the session. A draft only: not run, not tested and not zip-checked."
}
```

## Not verified
- Not run: the tests, php -l and the zip check are all still to do.
- The fingerprint is unchanged only if the session's diff touches nothing in ruleData().
- Assumption: GaugeTasks::BOUNDARIES covers every TIER5_WORDS key (the code falls back to the key itself).
- Assumption: GaugeTasks::add opens a Work ticket at Planning. The test leaves one team_settings "policy:<id>" row for a withdrawn test ticket.
- The step runs only once ops-policy has a Permissions level and is active.