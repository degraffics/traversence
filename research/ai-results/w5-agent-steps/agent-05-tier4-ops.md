Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'tier4-ops'];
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
        if ($step === 'tier4-ops') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'tier4-ops') && self::tier4OpsFor($pdo, $t) !== null;   // the COO (role 3): only proposes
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
            if ($step === 'tier4-ops') {   // proposes at every ceiling (STEP_AT), code only (no STEP_AI entry), $0; it writes nothing on the ticket
                $s = self::tier4OpsFor($pdo, $t); if (!$s) return '';
                $terr = (string) (GaugeTasks::BOUNDARIES[$s['territory']] ?? $s['territory']); $n = count($s['prior']);
                return self::log($pdo, $role, $id, $step, 'what it touches, its lane and the Founder rulings before it' . self::laneSeen($pdo, $t),
                    'Proposed: a Tier 4 review (it touches ' . lcfirst($terr) . '); Prior Ruling Check: ' . $n . ' ruling' . ($n === 1 ? '' : 's') . ' on it', 'proposed', '',
                    ['territory' => $s['territory'], 'lane' => $s['lane'], 'prior' => array_column($s['prior'], 'id'), 'adrs' => $s['adrs'], 'review' => self::tier4OpsWords($pdo, $s)],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### tier4OpsFor (added, after stallFor)
```php
    /**
     * The Chief Operating Officer's Tier 4 review (decisions/0180 §5, role 3; team-agents-rules.md row 05): an open Work ticket in the
     * Project Manager's or the Customer Service Manager's lane whose targets touch a high-risk territory (by what it touches, 0180 §4;
     * words alone never do). Once per ticket and territory: never again after a proposal for it, open, accepted or dismissed.
     * ['territory', 'lane', 'targets', 'prior' => [[id, what, ruled]], 'adrs'], or null.
     */
    public static function tier4OpsFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        if (in_array((string) ($t['state'] ?? ''), ['done', 'withdrawn'], true)) return null;
        try { $lane = TeamRoster::lane($pdo, $t); } catch (Throwable $x) { return null; }
        if (!in_array($lane, ['project-manager', 'customer-service-manager'], true)) return null;
        $tg = TeamRoster::ticketTargets($t); $b = self::touches($tg); if ($b === '') return null;
        $id = (int) $t['id'];
        try {
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'tier4-ops' AND state = 'proposed' AND proposal LIKE ? LIMIT 1");
            $st->execute([$id, '%"territory":"' . $b . '"%']); if ($st->fetchColumn()) return null;
        } catch (Throwable $x) { return null; }
        $adrs = array_values(array_map(fn ($a) => (string) $a['adr'], array_filter(GaugeTasks::adrs($pdo, $id), fn ($a) => $a['adr'] !== 'none')));
        return ['territory' => $b, 'lane' => $lane, 'targets' => $tg, 'prior' => self::priorRulings($pdo, $b, $id), 'adrs' => $adrs];
    }
```

### priorRulings (added, after tier4OpsFor)
```php
    /** The Prior Ruling Check: the latest Founder rulings (Resolution tickets) on the same territory, at most five, from our own queue. */
    private static function priorRulings(PDO $pdo, string $b, int $task): array
    {
        $out = [];
        try {
            // ASSUMPTION (not seen in the attached code, verify): a Resolution ticket's territory is its brief's 'boundary'
            // (GaugeTasks::brief, as briefDraft reads it), and one with cleared_at set has been answered by the Founder.
            $st = $pdo->prepare("SELECT id, what, cleared_at FROM control_gauge_tasks WHERE ticket = 'resolution' AND kind = 'fix' AND undone_at IS NULL AND id <> ? ORDER BY id DESC LIMIT 200");
            $st->execute([$task]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $br = GaugeTasks::brief($pdo, (int) $r['id']) ?? [];
                if ((string) ($br['boundary'] ?? '') !== $b) continue;
                $out[] = ['id' => (int) $r['id'], 'what' => mb_substr((string) $r['what'], 0, 120), 'ruled' => $r['cleared_at'] !== null];
                if (count($out) >= 5) break;
            }
        } catch (Throwable $x) {}
        return $out;
    }
```

### tier4OpsWords (added, after priorRulings)
```php
    /** The review's words, from the ticket's record and the queue's Founder rulings (no AI): what it touches, its lane, the Prior Ruling Check. */
    public static function tier4OpsWords(PDO $pdo, array $s): string
    {
        $terr = (string) (GaugeTasks::BOUNDARIES[$s['territory']] ?? $s['territory']);
        $prior = $s['prior'] ? implode('; ', array_map(fn ($p) => 'task #' . $p['id'] . ' (' . ($p['ruled'] ? 'answered' : 'still open') . '): ' . $p['what'], $s['prior'])) : 'no Founder ruling on this territory in the queue';
        try { $lane = TeamRoster::laneName($pdo, (string) $s['lane']); } catch (Throwable $x) { $lane = (string) $s['lane']; }
        return mb_substr('Tier 4 review (Chief Operating Officer, decisions/0180 §5): it touches ' . lcfirst($terr) . ', by ' . implode(', ', array_slice((array) $s['targets'], 0, 6)) . ', in ' . $lane . '\'s lane. '
            . 'Prior Ruling Check: ' . $prior . '. Decisions attached: ' . ($s['adrs'] ? implode(', ', $s['adrs']) : 'none') . '. '
            . 'A person checks the change against those rulings; where decisions/0180\'s rollout still asks for a Founder ruling (Tier 5), it waits for one.', 0, 1500);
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
        if ($r['step'] === 'tier4-ops') {   // the review is recorded as the accepting person's, in the logbook; nothing on the ticket is written over
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to review.');
            $settle();
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' Tier 4 review accepted, the Chief Operating Officer\'s proposal (run #' . $rid . '): ' . mb_substr((string) ($p['review'] ?? ''), 0, 300), $who, '', $tz);
            return 'Accepted: the Tier 4 review and its Prior Ruling Check are in the logbook for task #' . (int) $r['task_id'] . '. Nothing on the ticket changed.';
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
// tools/team-tests/team-coo-db.php — the Chief Operating Officer's tier4-ops step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:coo-test, runs the step as a test role row (never a test account), accepts its proposal,
// and withdraws the tickets at the end. Its runs stay in team_runs as test history (no DELETE). It never switches the runner,
// never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-coo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rules this release may not change
check('tier4-ops is built', TeamRunner::built('tier4-ops'));
check('its rule: the COO, team.tier4-ops, Executive, no department', TeamRunner::STEPS['tier4-ops'][0] === 'coo' && TeamRunner::STEPS['tier4-ops'][2] === 'team.tier4-ops'
    && TeamRunner::STEPS['tier4-ops'][3] === ['min' => 'executive', 'depts' => []]);
check('it proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['tier4-ops'])) === ['propose']);
check('it costs $0', TeamRunner::STEP_COST_MICROS['tier4-ops'] === 0);
check('code only: no STEP_AI entry, no paid API', !isset(TeamRunner::STEP_AI['tier4-ops']) && TeamRunner::AGENTS_API_LIVE === false);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'coo-tests'; $made = [];

// a change to /order.php: the Customer Service Manager's lane, the money territory
$cs = GaugeTasks::add($pdo, 'area:coo-test', 'COO test change to /order.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $cs;
$f = TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $cs));
check('finds a money change in the Customer Service lane', ($f['territory'] ?? '') === 'money' && ($f['lane'] ?? '') === 'customer-service-manager');
check('the Prior Ruling Check is a list', is_array($f['prior'] ?? null));
check('applies to it', TeamRunner::applies($pdo, 'tier4-ops', GaugeTasks::task($pdo, $cs)));

// a plain ticket in the Project Manager's lane touches no territory: nothing to review
$pl = GaugeTasks::add($pdo, 'area:coo-test', 'COO test plain ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $pl;
check('no territory: no review', TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $pl)) === null);

// a data change in the IT Manager's lane is the CTO's, not the COO's
$it = GaugeTasks::add($pdo, 'area:coo-test', 'COO test change to /admin/config/dbupdates ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $it;
check('another lane: not the COO\'s', TeamRunner::tier4OpsFor($pdo, GaugeTasks::task($pdo, $it)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $cs]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $cs)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$cs]);

// run it as the COO (a role row built here: Executive · Operations, as the rules list gives role 3)
$role = ['slug' => 'coo', 'name' => 'Chief Operating Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => 'ops'];
$before = GaugeTasks::task($pdo, $cs);
$line = TeamRunner::run($pdo, $before, 'tier4-ops', $role);
$r = TeamRunner::runs($pdo, $cs, 1)[0] ?? [];
check('run proposes, never acts', ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null);
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('the proposal carries the review and the Prior Ruling Check', ($p['territory'] ?? '') === 'money' && str_contains((string) ($p['review'] ?? ''), 'Prior Ruling Check'));
$after = GaugeTasks::task($pdo, $cs);
check('the ticket\'s words and owner are untouched', $after['what'] === $before['what'] && $after['why'] === $before['why'] && (string) $after['owner'] === '');
check('an open proposal holds a second one', !TeamRunner::applies($pdo, 'tier4-ops', $after));
try { TeamRunner::undo($pdo, (int) $r['id'], $who); check('undo of a proposal is refused', false); } catch (RuntimeException $x) { check('undo of a proposal is refused', true); }

$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
check('a person accepts it', str_starts_with($msg, 'Accepted'));
$after = GaugeTasks::task($pdo, $cs);
check('accepting writes nothing on the ticket', $after['what'] === $before['what'] && $after['why'] === $before['why']);
check('once per ticket and territory', TeamRunner::tier4OpsFor($pdo, $after) === null);
try { TeamRunner::accept($pdo, (int) $r['id'], $who); check('a second accept is refused', false); } catch (RuntimeException $x) { check('a second accept is refused', true); }

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'coo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What is the Chief Operating Officer's Tier 4 review on my ticket?
When a Work ticket in the Project Manager's or the Customer Service Manager's lane touches a high-risk territory (money, data, addresses, nations or privacy), judged by the pages, files, jobs or tables it names, the Chief Operating Officer agent proposes a Tier 4 review. The review says what the change touches and runs the Prior Ruling Check, which lists the Founder's earlier rulings on that territory and the decisions attached to the ticket. It is only a proposal. It never takes your ticket, never changes its words and spends nothing. When you press Accept, the review is written to the logbook under your name. When you press Dismiss, nothing changes, and it isn't proposed again for that territory. Where the rules still need a Founder ruling, the ticket still waits for one.

## release.json
```json
{
  "ticket": "Agent online 05 (wave 1): Chief Operating Officer (3)",
  "title": "The Chief Operating Officer's tier4-ops step: proposes the Tier 4 review with the Prior Ruling Check",
  "why": "Row 05 of handoffs/team-agents-rules.md, already in TeamRunner's rules (STEPS, STEP_AT, STEP_COST_MICROS). This adds only its code and names it in BUILT, so ruleData() and the decision tree's approval stay unchanged. It proposes at every ceiling, costs $0 and uses our own records only.",
  "changes": [
    {"what": "BUILT names tier4-ops", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): admits an open Work ticket in the PM or Customer Service lane that touches a high-risk territory, once per territory", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): logs a proposal with the review and the Prior Ruling Check; writes nothing on the ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): records the accepted review in the logbook as the accepting person's; Dismiss and Undo are unchanged", "where": "app/lib/TeamRunner.php"},
    {"what": "Added tier4OpsFor, priorRulings, tier4OpsWords", "where": "app/lib/TeamRunner.php"},
    {"what": "Staging test of the step", "where": "tools/team-tests/team-coo-db.php"},
    {"what": "Staff FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run. The session verifies that the fingerprint is unchanged, runs the test on staging and checks the zip. The role's Works words and its Permissions level (Executive · Operations) are set by the session. The test leaves its team_runs rows as test history."
}
```

## Not verified
- None of this was run: the fingerprint, the test and PHP 8.0 lint are all unchecked.
- Assumption: a Resolution brief's `boundary` holds its territory, and `cleared_at` means the Founder answered it.
- The test assumes `Access::canAs` allows Executive · Operations to take `team.tier4-ops`.
- Lane routing uses `TeamRoster::lane`, so a ticket that names no file or page gets no review.
- Whether the Team page shows the new accept wording needs a look on staging.