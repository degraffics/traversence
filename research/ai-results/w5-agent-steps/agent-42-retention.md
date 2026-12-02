Matches its row.

## TeamRunner.php

### RETENTION_SOURCE (added, after PM_SOURCE)
```php
    /** The source line a retention next-step ticket carries (and how the step never proposes on its own). Not a rule: not in ruleData. */
    public const RETENTION_SOURCE = 'the Partnerships & Retention Leads (next step for task #';
```

### RETENTION_PARTNER (added, after RETENTION_SOURCE)
```php
    /** A partner, by the ticket's own words (retention step). Wording, not a rule: not in ruleData. */
    public const RETENTION_PARTNER = '/\bpartner(s|ship|ships)?\b/i';
```

### RETENTION_CASE (added, after RETENTION_PARTNER)
```php
    /** A retention case, by the ticket's own words (retention step). Wording, not a rule: not in ruleData. */
    public const RETENTION_CASE = '/\b(retention|retain(ing)?|renewals?|renew(ing)?|churn(ed)?|lapsed|win[- ]back|leaving us)\b/i';
```

### RETENTION_QUIET_DAYS (added, after RETENTION_CASE)
```php
    /** After a person dismisses a retention proposal, the step stays quiet on that ticket this many days. Not a rule: not in ruleData. */
    public const RETENTION_QUIET_DAYS = 3;
```

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'retention'];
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
        if ($step === 'retention') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'retention')
            && !self::dismissedBefore($pdo, (int) $t['id'], 'retention', self::RETENTION_QUIET_DAYS) && self::retentionFor($pdo, $t) !== null;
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
            if ($step === 'retention') {   // proposes at every ceiling (STEP_AT), code only, $0: a person's Accept opens the next step
                if (self::mode($pdo, 'retention') !== 'propose') return '';
                $s = self::retentionFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its words, stage, age and gate' . self::laneSeen($pdo, $t), 'Proposed the next step for this ' . ($s['kind'] === 'partner' ? 'partner' : 'retention case') . ': "' . mb_substr($s['what'], 0, 160) . '"', 'proposed', '',
                    ['kind' => $s['kind'], 'next' => ['what' => $s['what'], 'why' => $s['why']]], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### retentionFor (added, after unstick)
```php
    /**
     * The Partnerships & Retention Leads' retention step (role 32): the next step for a partner or a retention case, from the
     * ticket's own record (code only, $0). Only an open Work ticket nobody but a Team role has, in the Sales lane or no other
     * lane's (the fallback), never one of its own next-step tickets or the Project Manager's Unstick tickets, and not while
     * a next step it opened is still open. [kind, what, why], or null.
     */
    public static function retentionFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        $o = (string) ($t['owner'] ?? ''); if ($o !== '' && !str_starts_with($o, 'system · ')) return null;   // never a ticket a person has
        $src = (string) ($t['source'] ?? '');
        if (str_starts_with($src, self::RETENTION_SOURCE) || str_starts_with($src, self::PM_SOURCE)) return null;
        $sg = (string) ($t['stage'] ?? ''); $names = GaugeTasks::stagesOf('work'); if (!isset($names[$sg])) return null;
        try { $lane = TeamRoster::lane($pdo, $t); } catch (Throwable $x) { return null; }
        if (!in_array($lane, ['sales-director', 'project-manager'], true)) return null;   // another lane's ticket is that lane's
        $id = (int) $t['id'];
        try {
            $st = $pdo->prepare("SELECT 1 FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL LIMIT 1");
            $st->execute([$id, self::RETENTION_SOURCE . $id . ')']); if ($st->fetchColumn()) return null;   // its next step is still open
        } catch (Throwable $x) { return null; }
        $words = implode("\n", [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? '')]);
        return self::retentionFrom($words, (string) $names[$sg][0], self::idleDays((string) (($t['stage_at'] ?? '') ?: $t['at']), time()), GaugeTasks::gate($pdo, $t), $id, TeamRoster::laneName($pdo, $lane));
    }
```

### retentionFrom (added, after retentionFor)
```php
    /**
     * retentionFor's rule, without the database. Partner onboarding is the Merchant Onboarding Specialists' step (onboarding), so
     * it is left to them. In order: what its gate still needs; money words go to the Accounting lane (this step never moves
     * money, offers no credit or refund); idle STALL_DAYS or more, a follow-up; else the first look a person takes.
     */
    public static function retentionFrom(string $words, string $stageName, int $days, array $missing, int $id, string $laneName): ?array
    {
        $partner = (bool) preg_match(self::RETENTION_PARTNER, $words); $case = (bool) preg_match(self::RETENTION_CASE, $words);
        if (!$partner && !$case) return null;
        if (!$case && preg_match('/\bonboard(ing|ed)?\b/i', $words)) return null;
        $kind = $case ? 'retention' : 'partner'; $what = $kind === 'partner' ? 'the partner' : 'the retention case';
        $money = (bool) preg_match(self::TIER5_WORDS['money'], $words);
        if ($missing) $next = 'Gather what it needs before anyone reaches out: ' . implode(', ', $missing);
        elseif ($money) $next = 'Ask the Accounting Manager\'s lane about any charge, credit or refund it mentions; this step never moves money';
        elseif ($days >= self::STALL_DAYS) $next = 'Follow up on ' . $what . ': it has waited ' . $days . ' days at ' . $stageName;
        else $next = $kind === 'partner' ? 'Check the partner\'s record, agree the next thing to do with them, and note it here'
            : 'Read why the account is leaving from its own record (its plan, orders and reports), then a person chooses what to offer';
        return ['kind' => $kind, 'what' => mb_substr('Next step for task #' . $id . ': ' . $next, 0, 240),
            'why' => mb_substr(ucfirst($what) . ' at ' . $stageName . ', ' . $days . ' day' . ($days === 1 ? '' : 's') . ' there' . ($money ? '; it mentions money, a high-risk territory: Accounting\'s, never this step\'s' : '')
                . '. Proposed by the Partnerships & Retention Leads (decisions/0180, role 32); its lane: ' . $laneName . '.', 0, 380)];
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
        if ($r['step'] === 'retention') {   // the next step opens as a child ticket (it keeps the lane), made by the person who accepts; the ticket's own words stay as written
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: no next step to open.');
            $n = (array) ($p['next'] ?? []); if (trim((string) ($n['what'] ?? '')) === '') throw new RuntimeException('The proposal holds no next step.');
            $cid = GaugeTasks::add($pdo, (string) $t['gauge'], mb_substr((string) $n['what'], 0, 240), (string) ($n['why'] ?? ''), self::RETENTION_SOURCE . (int) $t['id'] . ')', $who, 0, $tz, 'work', (int) $t['id']);
            $settle();
            return 'Accepted: task #' . $cid . ' opened as its next step, in its lane. Withdraw it on the queue to take it back.';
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
// tools/team-tests/team-retention-db.php — agent 42's retention step (Partnerships & Retention Leads, role 32) against a database,
// ON STAGING ONLY. It makes its own tickets on gauge area:retention-test, reads what the step would propose, runs it only if the
// role already holds a level that allows team.retention, accepts and dismisses its own proposals, and withdraws its tickets at the
// end. It never switches the runner, never touches the ceiling, the tree or a role's level, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-retention-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rules, as approved (handoffs/team-agents-rules.md row 42)
$S = TeamRunner::STEPS['retention'];
check('rule: partnerships, team.retention, Staff, no department', $S[0] === 'partnerships' && $S[2] === 'team.retention' && $S[3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['retention'])) === ['propose'] && count(TeamRunner::STEP_AT['retention']) === count(TeamRunner::CEILINGS));
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['retention'] === 0);
check('rule: code only', !isset(TeamRunner::STEP_AI['retention']) && TeamRunner::route('retention', true) === 'code');
check('built: named in BUILT', TeamRunner::built('retention'));

// the rule without the database
$p = TeamRunner::retentionFrom('Renewal for a lapsed member', 'Planning', 0, [], 7, 'Project Manager');
check('from: a retention case', ($p['kind'] ?? '') === 'retention' && str_starts_with($p['what'] ?? '', 'Next step for task #7: '));
check('from: a partner', (TeamRunner::retentionFrom('Partner asks for new photos', 'Building', 1, [], 8, 'Sales Director')['kind'] ?? '') === 'partner');
check('from: partner onboarding is left to agent 41', TeamRunner::retentionFrom('Partner onboarding for a new shop', 'Planning', 0, [], 8, 'x') === null);
check('from: nothing for an unrelated ticket', TeamRunner::retentionFrom('Fix the footer spacing', 'Planning', 9, [], 8, 'x') === null);
$m = TeamRunner::retentionFrom('Retention: the partner wants a refund', 'Building', 0, [], 9, 'x');
check('from: money goes to Accounting, never moved here', str_contains($m['what'] ?? '', 'Accounting') && str_contains($m['what'] ?? '', 'never moves money'));
check('from: its gate first', str_contains(TeamRunner::retentionFrom('Churned partner', 'Planning', 0, ['a goal'], 9, 'x')['what'] ?? '', 'a goal'));
check('from: a follow-up after 3 idle days', str_contains(TeamRunner::retentionFrom('Churned partner', 'Building', 5, [], 9, 'x')['what'] ?? '', '5 days'));

if (!Staging::here()) { echo "SKIP: the database checks, staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'retention-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: renewal for a lapsed partner ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$f = TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a));
check('for: finds the retention case', ($f['kind'] ?? '') === 'retention');
check('applies: the step has work on it', TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $a)));
$b = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: renewal check in /admin/config/switches ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('for: another lane\'s ticket is left to it', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $b)) === null);
$c0 = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: fix the footer ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c0;
check('applies: not a partner or retention ticket', !TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $c0)));

// a person's ticket is never worked (test data only, on staging)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
check('for: never a person\'s ticket', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a)) === null);
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

$role = TeamRoster::bySlug($pdo, 'partnerships');
if (!$role || !TeamRoster::can($role, 'team.retention', $S[3])[0]) {
    echo "SKIP: run, accept and dismiss (the partnerships role has no active level allowing team.retention yet)\n";
} else {
    $before = GaugeTasks::task($pdo, $a);
    TeamRunner::run($pdo, $before, 'retention', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, never done', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'retention');
    check('run: costs $0', (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $a);
    check('run: the ticket\'s words and owner unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner']);
    check('applies: no second proposal while one is open', !TeamRunner::applies($pdo, 'retention', $after));
    $refused = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $refused = true; }
    check('undo: a proposal is accepted or dismissed, never undone', $refused);
    $msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
    $cid = preg_match('/task #(\d+)/', $msg, $mm) ? (int) $mm[1] : 0; if ($cid) $made[] = $cid;
    $c = $cid ? GaugeTasks::task($pdo, $cid) : null;
    check('accept: opens the next step as its child ticket', $c && (int) $c['parent_id'] === $a && $c['source'] === TeamRunner::RETENTION_SOURCE . $a . ')');
    check('accept: the ticket\'s own words stay as written', GaugeTasks::task($pdo, $a)['what'] === $before['what']);
    check('for: quiet while its next step is open', TeamRunner::retentionFor($pdo, GaugeTasks::task($pdo, $a)) === null);
    check('for: never on its own next-step ticket', $c && TeamRunner::retentionFor($pdo, $c) === null);
    $twice = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $twice = true; }
    check('accept: a second Accept is refused', $twice);

    $d = GaugeTasks::add($pdo, 'area:retention-test', 'Retention test: partner asks about a co-op offer ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'retention', $role);
    $r2 = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    TeamRunner::dismiss($pdo, (int) ($r2['id'] ?? 0), $who);
    check('dismiss: nothing changed and it stays quiet 3 days', !TeamRunner::applies($pdo, 'retention', GaugeTasks::task($pdo, $d)) && ($r2['state'] ?? '') === 'proposed');
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'retention-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Partnerships & Retention Leads' "retention" step do to my tickets?
On staging, when the Team's runner is on, it reads open Work tickets about a partner or a retention case (a renewal, a lapsed or leaving account) that sit in the Sales lane or no other lane's. On each one it suggests a single next step, such as gathering what the ticket still needs, asking Accounting about a charge or refund it mentions, or following up after three quiet days. It only suggests: nothing changes until you press Accept. Accept opens the next step as a new child ticket in the same lane, under your name. To take it back, withdraw that ticket on the queue. Dismiss leaves everything as it was, and the step stays quiet on that ticket for three days. It never takes a ticket a person has, never rewrites anyone's words, never moves money or offers a credit, and costs nothing: it reads only our own records.

## release.json
```json
{
  "ticket": "Agent online 42 (wave 4): Partnerships & Retention Leads (32), its step retention",
  "title": "Agent 42: the retention step proposes the next step for a partner or a retention case",
  "why": "handoffs/team-agents-rules.md row 42, approved with the Founder's one press (decisions/0180 §2, ruling B): proposes at every ceiling, $0, team.retention at Staff. The step's rule entries are already live (release #346), and this release adds only its code, so ruleData() and the fingerprint stay as they are.",
  "changes": [
    {"what": "BUILT names 'retention'", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "Constants RETENTION_SOURCE, RETENTION_PARTNER, RETENTION_CASE and RETENTION_QUIET_DAYS (outside ruleData)", "where": "app/lib/TeamRunner.php, after PM_SOURCE"},
    {"what": "applies() admits an open Work ticket about a partner or retention case, with no open or recently dismissed proposal", "where": "app/lib/TeamRunner.php applies()"},
    {"what": "run() logs a proposal (never an act) through self::log()", "where": "app/lib/TeamRunner.php run()"},
    {"what": "retentionFor() and retentionFrom(): the code-only rule, from the ticket's own record", "where": "app/lib/TeamRunner.php, after unstick()"},
    {"what": "accept() opens the accepted next step as a child Work ticket, made by the person who accepts", "where": "app/lib/TeamRunner.php accept()"},
    {"what": "Database test for the step", "where": "tools/team-tests/team-retention-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "There is no migration and no new SQL UPDATE or DELETE. undo() is unchanged: it already refuses a proposal, and an accepted next step is taken back by withdrawing its ticket (GaugeTasks::withdraw). The role 'partnerships' needs Staff (no department), set by the session under the Founder's ruling of 2026-11-28, and the step can't run until that is set. No CHARTERS entry is added. The session must confirm that the fingerprint is unchanged before and after the release."
}
```

## Not verified
- None of this has been run: the PHP lint, the test on staging, the fingerprint comparison and the zip check are still to do.
- Assumption: GaugeTasks::add() creates kind 'fix' at a Work stage, as stallFor()'s child query implies.
- Assumption: GaugeTasks::stagesOf('work') holds every open Work stage, and GaugeTasks::task() returns cleared_at and undone_at.
- The word lists are new and still need a person to review them, including lane fallback overlap with the Project Manager's tickets.
- Whether the role 'partnerships' exists, is active and holds Staff on staging (the test skips its run part if not).