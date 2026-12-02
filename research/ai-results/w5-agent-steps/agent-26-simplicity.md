Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'simplicity'];
```

### SIMPLICITY_LIMITS (added, after PM_SOURCE)
```php
    /**
     * When the Cognitive Load & Simplicity Guardian's simplicity step proposes a trim (wording and thresholds, not rules: not in
     * ruleData, so the fingerprint stays). More than 'items' things in a ticket's In scope keeps the first 'keep'; more than
     * one screen named keeps the first (one screen, one clear next action).
     */
    public const SIMPLICITY_LIMITS = ['items' => 4, 'keep' => 3];
```

### SIMPLE_SOURCE (added, after SIMPLICITY_LIMITS)
```php
    /** The source line a ticket split off by an accepted simplicity proposal carries (and how it never splits its own split). */
    public const SIMPLE_SOURCE = 'the Cognitive Load & Simplicity Guardian (split of task #';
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
        if ($step === 'simplicity') return $tk === 'work' && !self::proposedBefore($pdo, (int) $t['id'], 'simplicity') && self::simplicityFor($pdo, $t) !== null;   // once per ticket: open, accepted or dismissed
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
            if ($step === 'simplicity') {   // code only (not in STEP_AI), proposes at every ceiling (STEP_AT): it writes nothing on the ticket
                $s = self::simplicityFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its scope and the screens it names' . self::laneSeen($pdo, $t), 'Proposed: trim it (' . $s['why'] . '); move ' . count($s['move']) . ' part' . (count($s['move']) === 1 ? '' : 's') . ' to its own ticket', 'proposed', '', $s,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### simplicityFor (added, after sequenceFrom)
```php
    /**
     * The Cognitive Load & Simplicity Guardian's simplicity step (decisions/0180 appendix row 15): is a Work ticket, before its
     * build brief, heavier than one screen and one clear next action? Read from its own record only (In scope, what, goal).
     * ['keep', 'screen', 'move', 'why'], or null. Never its own split again.
     */
    public static function simplicityFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || !in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true)) return null;
        if (($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null || trim((string) ($t['build_brief'] ?? '')) !== '') return null;
        if (str_starts_with((string) ($t['source'] ?? ''), self::SIMPLE_SOURCE)) return null;
        $screens = [];
        foreach (TeamRoster::ticketTargets(['what' => (string) ($t['what'] ?? ''), 'why' => (string) ($t['in_scope'] ?? ''), 'goal' => (string) ($t['goal'] ?? '')]) as $tg)
            if (str_starts_with($tg, 'path:') && !str_contains($tg, '/api/')) $screens[] = substr($tg, 5);   // a page a person sees; an API isn't a screen
        return self::simplicityFrom((string) ($t['in_scope'] ?? ''), array_values(array_unique($screens)));
    }
```

### simplicityFrom (added, after simplicityFor)
```php
    /** simplicityFor's rule, without the database: too many things in scope keeps the first few; more than one screen keeps the first. */
    public static function simplicityFrom(string $scope, array $screens): ?array
    {
        $items = array_values(array_filter(array_map(fn ($x) => trim((string) preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $x)), preg_split('/\r?\n|;/', $scope) ?: []), fn ($x) => $x !== ''));
        $max = (int) self::SIMPLICITY_LIMITS['items']; $keep = (int) self::SIMPLICITY_LIMITS['keep'];
        $why = []; $move = [];
        if (count($items) > $max) { $move = array_slice($items, $keep); $why[] = count($items) . ' things in its scope: keep the first ' . $keep; }
        if (count($screens) > 1) { foreach (array_slice($screens, 1) as $sc) $move[] = 'its change to ' . $sc; $why[] = count($screens) . ' screens: keep ' . $screens[0] . ' (one screen, one clear next action)'; }
        if (!$move) return null;
        return ['keep' => count($items) > $max ? array_slice($items, 0, $keep) : $items, 'screen' => (string) ($screens[0] ?? ''), 'move' => array_map(fn ($m) => mb_substr((string) $m, 0, 200), $move), 'why' => implode('; ', $why)];
    }
```

### proposedBefore (added, after simplicityFrom)
```php
    /** Has this step ever proposed on this ticket (open, accepted or dismissed)? On a read error: yes, so nothing is proposed twice. */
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
        if ($r['step'] === 'simplicity') {   // the trimmed part opens as its own ticket under this one (same lane); this ticket's words stay as a person wrote them
            $tid = (int) $r['task_id']; $t = GaugeTasks::task($pdo, $tid);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to trim.');
            $move = array_values(array_filter(array_map(fn ($m) => trim((string) $m), (array) ($p['move'] ?? [])), fn ($m) => $m !== ''));
            if (!$move) { $settle(); return 'Accepted: nothing to move.'; }
            $cid = GaugeTasks::add($pdo, (string) $t['gauge'], mb_substr('Split from task #' . $tid . ': ' . $move[0], 0, 200),
                mb_substr('Trimmed from task #' . $tid . ' (one screen, one clear next action), on ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . '\'s proposal: ' . implode('; ', $move), 0, 1000),
                self::SIMPLE_SOURCE . $tid . ')', $who, 0, $tz, 'work', $tid);
            $settle();
            return 'Accepted: task #' . $cid . ' opened for what moves. Task #' . $tid . '\'s In scope is left as written: ✎ Edit it to take those parts out (its History keeps the old words).';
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
// tools/team-tests/team-simplicity-db.php — the Cognitive Load & Simplicity Guardian's simplicity step against a database,
// ON STAGING ONLY. It makes its own tickets on gauge area:simplicity-test, runs the step on them, accepts or dismisses its
// proposals, and withdraws every ticket at the end (its team_runs rows stay, as every run's do). It never switches the runner,
// never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-simplicity-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged from the approved list (team-agents-rules.md row 26)
$rd = TeamRunner::ruleData();
check('rule: role, action and default as approved', $rd['steps']['simplicity'] === ['cognitive-load', 'team.simplicity', ['min' => 'staff', 'depts' => []]]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['simplicity'])) === ['propose']);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['simplicity'] === 0 && !isset(TeamRunner::STEP_AI['simplicity']) && TeamRunner::route('simplicity', true) === 'code');
check('built: named in BUILT', TeamRunner::built('simplicity'));

// the rule without the database
$six = "- one\n- two\n- three\n- four\n- five\n- six";
$s = TeamRunner::simplicityFrom($six, []);
check('from: six things keep three, move three', count($s['keep'] ?? []) === 3 && count($s['move'] ?? []) === 3 && ($s['move'][0] ?? '') === 'four');
check('from: two things on one screen are left alone', TeamRunner::simplicityFrom("one; two", ['/place/x.php']) === null);
$s = TeamRunner::simplicityFrom('one', ['/place/a.php', '/user/b.php']);
check('from: two screens keep the first', ($s['screen'] ?? '') === '/place/a.php' && count($s['move'] ?? []) === 1);

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'simplicity-tests'; $made = [];
$mk = function (string $what, string $scope) use ($pdo, $who, &$made): int {
    $id = GaugeTasks::add($pdo, 'area:simplicity-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id;
    // test data only, on staging (data_reason: the step reads In scope; the PM's test sets its own fields the same way)
    $pdo->prepare('UPDATE control_gauge_tasks SET in_scope = ? WHERE id = ?')->execute([$scope, $id]);
    return $id;
};
$heavy = $mk('Simplicity test heavy', $six);
$light = $mk('Simplicity test light', "one\ntwo");
check('applies: a heavy ticket has work', TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $heavy)));
check('applies: a light ticket has none', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $light)));

// a person's ticket is never worked (pick's mayWork)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $heavy]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $heavy)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$heavy]);

// the role, as the roster holds it; a stand-in row with the level its step asks for when the roster has none
$role = TeamRoster::bySlug($pdo, 'cognitive-load') ?: ['slug' => 'cognitive-load', 'name' => 'Cognitive Load & Simplicity Guardian', 'status' => 'active', 'kind' => 'keeper', 'acts_level' => 'staff', 'acts_dept' => ''];
[$ok, $no] = TeamRoster::can($role, 'team.simplicity', ['min' => 'staff', 'depts' => []]);
if (!$ok) {
    echo 'SKIP: the role can\'t take team.simplicity here (' . $no . '): its level is set on Permissions' . "\n";
} else {
    $before = GaugeTasks::task($pdo, $heavy);
    $line = TeamRunner::run($pdo, $before, 'simplicity', $role);
    $run = TeamRunner::runs($pdo, $heavy, 1)[0] ?? [];
    $p = json_decode((string) ($run['proposal'] ?? ''), true) ?: [];
    check('run: proposes, does nothing', ($run['state'] ?? '') === 'proposed' && ($run['step'] ?? '') === 'simplicity' && str_contains($line, 'Proposed: trim it'));
    check('run: costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
    check('run: moves three things', count($p['move'] ?? []) === 3);
    $after = GaugeTasks::task($pdo, $heavy);
    check('run: the ticket\'s words and owner are untouched', $after['in_scope'] === $before['in_scope'] && $after['what'] === $before['what'] && (string) $after['owner'] === (string) $before['owner']);
    check('applies: no second proposal while one is open', !TeamRunner::applies($pdo, 'simplicity', $after));
    $undo = '';
    try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undo = $x->getMessage(); }
    check('undo: a proposal has nothing to undo', str_contains($undo, 'Accept or Dismiss'));

    $msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
    preg_match('/task #(\d+) opened/', $msg, $m); $cid = (int) ($m[1] ?? 0); if ($cid) $made[] = $cid;
    $c = $cid ? GaugeTasks::task($pdo, $cid) : null;
    check('accept: opens the split under it', $c && (int) $c['parent_id'] === $heavy && str_starts_with((string) $c['source'], TeamRunner::SIMPLE_SOURCE));
    check('accept: the split names what moved', $c && str_contains((string) $c['why'], 'four') && str_contains((string) $c['why'], 'six'));
    check('accept: the ticket\'s In scope is left as written', GaugeTasks::task($pdo, $heavy)['in_scope'] === $before['in_scope']);
    check('accept: never on its own split', $c && TeamRunner::simplicityFor($pdo, $c) === null);
    check('applies: once per ticket, after it\'s accepted', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $heavy)));
    $again = '';
    try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = $x->getMessage(); }
    check('accept: a second accept is refused', str_contains($again, 'already'));

    // a dismissed proposal changes nothing and isn't made again
    $other = $mk('Simplicity test dismissed', $six);
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $other), 'simplicity', $role);
    $r2 = TeamRunner::runs($pdo, $other, 1)[0] ?? [];
    TeamRunner::dismiss($pdo, (int) ($r2['id'] ?? 0), $who);
    $st = $pdo->prepare('SELECT COUNT(*) FROM control_gauge_tasks WHERE parent_id = ?'); $st->execute([$other]);
    check('dismiss: no split opened', (int) $st->fetchColumn() === 0);
    check('dismiss: not proposed again', !TeamRunner::applies($pdo, 'simplicity', GaugeTasks::task($pdo, $other)));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'simplicity-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Cognitive Load & Simplicity Guardian suggest on my Work ticket, and what happens if I accept it?
When a Work ticket at Planning or Building, before its build brief, lists more than four things in its In scope, or names more than one screen, the Cognitive Load & Simplicity Guardian suggests trimming it: keep the first three things, or the first screen, so the ticket has one screen and one clear next action, and move the rest to their own ticket. It suggests this once per ticket, reads only the ticket's own record, costs nothing, and never works a ticket a person has. Nothing changes until you choose. **Accept** opens a new Work ticket under yours, in the same lane, holding the parts that move. Your In scope stays exactly as you wrote it, so take those parts out yourself with ✎ Edit, which keeps the old words in its History. **Dismiss** changes nothing, and it won't suggest the trim again. If you accepted by mistake, withdraw the new ticket from the Work queue.

## release.json
```json
{
  "ticket": "Agent online 26 (wave 3): Cognitive Load & Simplicity Guardian (15)",
  "title": "The Cognitive Load & Simplicity Guardian's simplicity step: proposes trimming a heavy ticket",
  "why": "Agent 26's line in handoffs/team-agents-rules.md: 'simplicity' proposes trimming a ticket's scope or a screen that grows heavy (one screen, one clear next action), proposing at every ceiling, at $0. Its rule entries are already live and approved (release #346), so this release adds only the step's code and names it in BUILT. ruleData() is unchanged, so the decision tree's fingerprint and the Founder's approval stand.",
  "changes": [
    {"what": "BUILT names 'simplicity'", "where": "app/lib/TeamRunner.php"},
    {"what": "SIMPLICITY_LIMITS and SIMPLE_SOURCE (thresholds and source line, outside ruleData)", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): a Work ticket at Planning or Building with no brief yet, proposed at most once, when simplicityFor finds it heavy", "where": "app/lib/TeamRunner.php"},
    {"what": "simplicityFor / simplicityFrom / proposedBefore: more than 4 things in In scope keeps the first 3; more than one screen keeps the first", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): logs a proposal through self::log; writes nothing on the ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): opens the moved parts as a child Work ticket (same lane) through GaugeTasks::add; the ticket's own words stay as written", "where": "app/lib/TeamRunner.php"},
    {"what": "Database test on staging", "where": "tools/team-tests/team-simplicity-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run. No migration, no new SQL UPDATE or DELETE in TeamRunner.php, no outside service, no paid AI. The step never moves money, never writes over a person's words (Accept leaves In scope as written) and never takes a ticket. undo() is unchanged: a proposal has nothing to undo, and an accepted split is withdrawn from the queue. The role's Works words and its Permissions level (Staff, no department, per the 2026-11-28 ruling table) are set by the session."
}
```

## Not verified
- None of this has been run: syntax, the test and the zip check are the session's to do.
- I assumed GaugeTasks::task() returns in_scope, parent_id and source, as frontOf() and stallFor() read them.
- Whether ticketTargets() picks up screens named only in In scope (passed as 'why') is untested against real tickets.
- The thresholds (4 items, keep 3) are my reading of "grows heavy". The Founder hasn't seen them, but they are outside ruleData.
- The fingerprint is unchanged by reading only: no one has compared hashes before and after.