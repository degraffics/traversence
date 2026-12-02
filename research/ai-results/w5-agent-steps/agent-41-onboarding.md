Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'onboarding'];
```

### ONB_SOURCE (added, after PM_SOURCE)
```php
    /** The source line the Merchant Onboarding Specialists' next-step tickets carry (so it never proposes on its own). Not a rule: not in ruleData. */
    public const ONB_SOURCE = 'the Merchant Onboarding Specialists (onboarding of task #';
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
        if ($step === 'onboarding') return $tk === 'work' && in_array($sg, ['planning', 'building'], true)
            && !self::openProposal($pdo, (int) $t['id'], 'onboarding') && !self::dismissedBefore($pdo, (int) $t['id'], 'onboarding', 0) && self::onboardingFor($pdo, $t) !== null;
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
            if ($step === 'onboarding') {   // proposes at every ceiling (STEP_AT); code only (no STEP_AI entry), $0; a person accepts
                $o = self::onboardingFor($pdo, $t); if (!$o) return '';
                return self::log($pdo, $role, $id, $step, 'its words, its lane and what it names' . self::laneSeen($pdo, $t), 'Proposed: open "' . mb_substr($o['what'], 0, 120) . '" in its lane (' . $o['kind'] . ')', 'proposed', '', ['onboarding' => $o],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### onboardingFor (added, after unstick)
```php
    /**
     * The next step for a business claim, lead or partner onboarding (the Merchant Onboarding Specialists, role 31): from the
     * ticket's own record only, in the Sales lane, never on its own next-step tickets or the Project Manager's. Else null.
     */
    public static function onboardingFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        $src = (string) ($t['source'] ?? ''); if (str_starts_with($src, self::ONB_SOURCE) || str_starts_with($src, self::PM_SOURCE)) return null;
        $id = (int) $t['id'];
        try { $lane = TeamRoster::lane($pdo, $t); $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) { return null; }
        if (self::onboardingOpen($pdo, $id)) return null;
        return self::onboardingFrom(implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), $src, (string) ($t['goal'] ?? '')]), $tg, $lane, $id);
    }
```

### onboardingFrom (added, after onboardingFor)
```php
    /**
     * onboardingFor's rule, without the database: only the Sales lane; nothing that touches a high-risk territory or whose words
     * speak of money or private details (it never moves money; those go to their own review). Claim, then partner, then lead.
     */
    public static function onboardingFrom(string $text, array $targets, string $lane, int $id): ?array
    {
        if ($lane !== 'sales-director' || $id < 1) return null;
        if (self::touches($targets) !== '' || preg_match(self::TIER5_WORDS['money'], $text) || preg_match(self::TIER5_WORDS['privacy'], $text)) return null;
        $all = $text . ' ' . implode(' ', $targets);
        $why = ' Proposed by the Merchant Onboarding Specialists (decisions/0180 appendix, role 31) from task #' . $id . '\'s own record; a person does it.';
        if (preg_match('/\bclaim(s|ed|ing)?\b/i', $all)) return ['kind' => 'claim', 'what' => 'Claim, next step for task #' . $id . ': check the claim against the listing we hold, then answer the business',
            'why' => 'A business claim waits on its check.' . $why];
        if (preg_match('/\bpartners?(hips?)?\b/i', $all)) return ['kind' => 'partner', 'what' => 'Partner onboarding, next step for task #' . $id . ': agree its start date and its first listing, within the zero-commission commitment',
            'why' => 'A partner onboarding waits on its start.' . $why];
        if (preg_match('/\b(leads?|prospects?|sign[- ]?ups?|onboard(ing|ed)?)\b/i', $all)) return ['kind' => 'lead', 'what' => 'Lead, next step for task #' . $id . ': send the business our onboarding guide and record its answer on this ticket',
            'why' => 'A lead waits on its first contact.' . $why];
        return null;
    }
```

### onboardingOpen (added, after onboardingFrom)
```php
    /** Is a next-step ticket from this step open on this ticket? (Unreadable: yes, so nothing is proposed twice.) */
    private static function onboardingOpen(PDO $pdo, int $id): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL LIMIT 1"); $st->execute([$id, self::ONB_SOURCE . $id . ')']); return (bool) $st->fetchColumn(); }
        catch (Throwable $x) { return true; }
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
        if ($r['step'] === 'onboarding') {   // the next step opened as a new child ticket by the person who accepts (it keeps the Sales lane); the ticket's own words are untouched
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to onboard.');
            $o = (array) ($p['onboarding'] ?? []); if (trim((string) ($o['what'] ?? '')) === '') throw new RuntimeException('The proposal has no next step in it.');
            if (self::onboardingOpen($pdo, (int) $t['id'])) { $settle(); return 'Accepted: its next-step ticket is already open.'; }
            $cid = GaugeTasks::add($pdo, (string) $t['gauge'], (string) $o['what'], (string) ($o['why'] ?? ''), self::ONB_SOURCE . (int) $t['id'] . ')', $who, 0, $tz, 'work', (int) $t['id']);
            $settle();
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $t['id'] . ' next step opened as task #' . $cid . ' (accepting the Merchant Onboarding Specialists\' run #' . $rid . '); Withdraw it on the queue to take it back', $who, '', $tz);
            return 'Accepted: task #' . $cid . ' opened with its next step, in its lane. Withdraw it on the queue to take it back.';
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
// tools/team-tests/team-onboarding-db.php — agent 41's onboarding step (Merchant Onboarding Specialists, role 31) against a
// database, ON STAGING ONLY. It makes its own tickets on gauge area:onb-test, reads what the step would propose, and withdraws
// them at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-onboarding-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (team-agents-rules.md row 41): no difference allowed
check('rule: role growth, team.onboarding, Staff, no department', TeamRunner::STEPS['onboarding'][0] === 'growth' && TeamRunner::STEPS['onboarding'][2] === 'team.onboarding'
    && TeamRunner::STEPS['onboarding'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['onboarding'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['onboarding'] === 0);
check('rule: code only (no STEP_AI entry), the paid API off', !isset(TeamRunner::STEP_AI['onboarding']) && TeamRunner::route('onboarding', true) === 'code' && TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('onboarding'));

// the rule without the database
$c = TeamRunner::onboardingFrom('A business claim for its listing', ['path:/claim'], 'sales-director', 7);
check('pure: a claim', ($c['kind'] ?? '') === 'claim' && str_contains($c['what'], 'task #7'));
check('pure: a partner', (TeamRunner::onboardingFrom('New partner wants to start', [], 'sales-director', 7)['kind'] ?? '') === 'partner');
check('pure: a lead', (TeamRunner::onboardingFrom('A lead from the market page', [], 'sales-director', 7)['kind'] ?? '') === 'lead');
check('pure: another lane gets nothing', TeamRunner::onboardingFrom('A business claim', [], 'project-manager', 7) === null);
check('pure: money words get nothing', TeamRunner::onboardingFrom('A partner asks for a refund', [], 'sales-director', 7) === null);
check('pure: private details get nothing', TeamRunner::onboardingFrom('A lead left a phone number', [], 'sales-director', 7) === null);
check('pure: a high-risk territory gets nothing', TeamRunner::onboardingFrom('A business claim', ['path:/order.php'], 'sales-director', 7) === null);
check('pure: no kind, nothing', TeamRunner::onboardingFrom('Tidy the sales page', [], 'sales-director', 7) === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'onb-tests'; $made = [];

// a claim ticket the Sales lane holds, at Planning, unowned
$cl = GaugeTasks::add($pdo, 'area:onb-test', 'Onboarding test: a business claim on /claim ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $cl;
$t = GaugeTasks::task($pdo, $cl);
check('db: the claim ticket is in the Sales lane', TeamRoster::lane($pdo, $t) === 'sales-director');
$o = TeamRunner::onboardingFor($pdo, $t);
check('db: it proposes the claim\'s next step', ($o['kind'] ?? '') === 'claim');
check('db: applies() admits it', TeamRunner::applies($pdo, 'onboarding', $t));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $cl]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $cl)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$cl]);

// a ticket in another lane: nothing
$pm = GaugeTasks::add($pdo, 'area:onb-test', 'Onboarding test: reorder the stand-up notes ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $pm;
check('db: a ticket outside the Sales lane gets nothing', !TeamRunner::applies($pdo, 'onboarding', GaugeTasks::task($pdo, $pm)));

// the run and Accept, only when the session has given growth its level (Staff)
$r = TeamRoster::bySlug($pdo, 'growth');
if ($r && TeamRoster::can($r, 'team.onboarding', TeamRunner::STEPS['onboarding'][3])[0]) {
    $line = TeamRunner::run($pdo, $t, 'onboarding', $r);
    check('run: proposes, never acts', str_contains($line, 'Proposed:'));
    $run = TeamRunner::runs($pdo, $cl, 1)[0] ?? [];
    check('run: logged as a proposal with no Undo data', ($run['state'] ?? '') === 'proposed' && $run['undo_data'] === null && (int) $run['cost_micros'] === 0);
    check('run: no second proposal while one is open', !TeamRunner::applies($pdo, 'onboarding', GaugeTasks::task($pdo, $cl)));
    $msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
    preg_match('/task #(\d+)/', $msg, $m); $kid = (int) ($m[1] ?? 0); if ($kid) $made[] = $kid;
    $k = $kid ? GaugeTasks::task($pdo, $kid) : null;
    check('accept: opens a child ticket with the next step', $k && (int) $k['parent_id'] === $cl && str_starts_with((string) $k['source'], TeamRunner::ONB_SOURCE));
    check('accept: the ticket\'s own words are untouched', (string) GaugeTasks::task($pdo, $cl)['what'] === (string) $t['what']);
    check('accept: never proposes on its own child', $k && TeamRunner::onboardingFor($pdo, $k) === null);
    check('accept: an open child holds a new proposal', TeamRunner::onboardingFor($pdo, GaugeTasks::task($pdo, $cl)) === null);
    $err = ''; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $err = $x->getMessage(); }
    check('undo: a proposal has nothing to undo (Withdraw the child instead)', $err !== '');
} else echo "SKIP: run and Accept (growth has no Staff level yet: the session gives it)\n";

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'onb-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Merchant Onboarding Specialists' "onboarding" suggestion on a ticket mean?
When a Work ticket in the Sales lane is about a business claiming its listing, a new lead, or a partner getting started, the Merchant Onboarding Specialists read only that ticket's own record and suggest one next step: check a claim against the listing we hold, send a lead our onboarding guide, or agree a partner's start date and first listing. It's only a suggestion and changes nothing. Accept opens a new Work ticket, a child of yours in the same lane, with that step written out; your ticket's words stay exactly as you wrote them. Dismiss leaves everything as it is, and it won't suggest on that ticket again. To take an accepted step back, Withdraw the new ticket on the queue. It never works a ticket a person has. It never touches anything about money or private details: those go to their own review. It costs nothing, because it uses no outside service and no paid AI.

## release.json
```json
{
  "ticket": "Agent online 41 (wave 4): Merchant Onboarding Specialists (31), step onboarding",
  "title": "Merchant Onboarding Specialists: propose the next step for a claim, lead or partner onboarding",
  "why": "Row 41 of handoffs/team-agents-rules.md, under Jason's one approval (ruling B, decisions/0180 §2). The rule entries are already live, so this adds only the step's code and names it in BUILT; ruleData() and the fingerprint are unchanged.",
  "changes": [
    {"what": "BUILT names onboarding; ONB_SOURCE added (not a rule)", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): admits an open Work ticket at Planning or Building in the Sales lane about a claim, lead or partner, with no open or dismissed proposal and no open next-step ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): proposes the next step and logs it through self::log(), $0, code only", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): opens the next step as a child Work ticket by the accepting person; the ticket's own words are untouched", "where": "app/lib/TeamRunner.php"},
    {"what": "onboardingFor, onboardingFrom, onboardingOpen added", "where": "app/lib/TeamRunner.php"},
    {"what": "Database test, staging only", "where": "tools/team-tests/team-onboarding-db.php"}
  ],
  "notes": "Proposes at every ceiling; never acts, so it has no Undo of its own. An accepted step is taken back by Withdrawing its child ticket. It skips money and privacy words and any high-risk territory. It never takes a ticket a person has (mayWork). The session gives role growth its level, Staff with no department (the rules file's table), and names it in the Live notification. The Works words are also set by the session. No migration, no new UPDATE or DELETE."
}
```

## Not verified
- None of this was run: php -l, the test, and the zip check are for the session.
- I assumed GaugeTasks::add's 6th to 10th parameters (0, tz, 'work', parent) behave as unstick() uses them. They are not visible here.
- ruleData() was not touched, but the fingerprint still needs re-checking against 6bb0fdf81313c33b….
- Lane routing of the test fixture through /claim to sales-director is read from LANE_ROUTES and is not run.
- The Team page's "Its steps" wording for growth after BUILT changes has not been checked.