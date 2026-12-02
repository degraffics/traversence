Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'triage-sales'];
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
        // the Sales Director's triage (agent 38, row 38): a Work ticket at Planning in the Sales lane, triaged once (open, accepted or dismissed)
        if ($step === 'triage-sales') return $tk === 'work' && $sg === 'planning' && !self::proposedBefore($pdo, (int) $t['id'], 'triage-sales') && self::salesTriageFor($pdo, $t) !== null;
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
            if ($step === 'triage-sales') {   // proposes at every ceiling (STEP_AT); code only (not in STEP_AI); writes nothing on the ticket
                if (self::mode($pdo, 'triage-sales') !== 'propose') return '';
                $s = self::salesTriageFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its words and what it names' . self::laneSeen($pdo, $t), 'Proposed triage: ' . $s['area_name'] . ', Tier ' . $s['tier'] . ', to the ' . $s['to_name'] . ' (' . count($s['checks']) . ' checks)', 'proposed', '', $s,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### salesTriageFor (added, after sequenceFrom)
```php
    /** The Sales Director's triage for a ticket (triage-sales): only a Work ticket in the Sales lane (TeamRoster::lane), else null. */
    public static function salesTriageFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        try { if (TeamRoster::lane($pdo, $t) !== 'sales-director') return null; $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) { return null; }
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        return self::salesTriageFrom($text, $tg);
    }
```

### salesTriageFrom (added, after salesTriageFor)
```php
    /**
     * salesTriageFor's rule, without the database (decisions/0180 §5, appendix row 14: leads, onboarding, partnerships, retention):
     * [area, area_name, tier, territory, flag, to, to_name, checks], or null when code doesn't settle its area (then nothing is
     * proposed: STEP_AI holds no rung past code for this step). What it names decides first, then its words. Reading only.
     */
    public static function salesTriageFrom(string $text, array $targets): ?array
    {
        $areas = [   // area => [name, the specialist's slug, its name, words, targets]
            'onboarding' => ['Onboarding', 'growth', 'Merchant Onboarding Specialists', '/\b(onboard(ing|ed)?|claims?|claimed|storefronts?|sign[- ]?ups?)\b/i', ['lib:Claims', 'lib:Storefront', 'path:/claim', 'path:/storefront', 'path:/admin/claims']],
            'partnerships' => ['Partnerships', 'partnerships', 'Partnerships & Retention Leads', '/\bpartners?(hips?)?\b/i', ['lib:Partners', 'path:/admin/partners']],
            'retention' => ['Retention', 'partnerships', 'Partnerships & Retention Leads', '/\b(retention|retain|renewals?|churn(ed)?|win[- ]?back|lapsed)\b/i', []],
            'leads' => ['Leads', 'growth', 'Merchant Onboarding Specialists', '/\b(leads?|prospects?|enquir(y|ies)|inquir(y|ies))\b/i', []],
        ];
        $area = '';
        foreach ($areas as $k => $a) { foreach ($targets as $tg) foreach ($a[4] as $m) {
            if (strcasecmp((string) $tg, $m) === 0 || (str_starts_with($m, 'path:') && str_starts_with(strtolower((string) $tg), strtolower($m)))) { $area = $k; break 3; } } }
        if ($area === '') foreach ($areas as $k => $a) if (preg_match($a[3], $text)) { $area = $k; break; }
        if ($area === '') return null;
        [$tier, $b, $flag] = self::tier($text, $targets);
        $checks = [
            'leads' => ['where the lead came from, and that it asked to be contacted (no personal details copied into the ticket)'],
            'onboarding' => ['the business\'s claim and the proof it holds the business', 'the next step the business sees: one clear action'],
            'partnerships' => ['what the partner gives and gets, within the zero-commission commitment'],
            'retention' => ['why it lapsed or is leaving, from our own records', 'no price or plan change here: that is the Accounting lane\'s'],
        ][$area];
        if ($tier === 5) $checks[] = 'a Founder ruling (Tier 5): it touches ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$b] ?? $b));
        if ($flag === 'money') $checks[] = 'words suggest money: the CFO\'s Tier 4 review (tier4-money); this step never moves money';
        elseif ($flag !== '') $checks[] = 'words suggest ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$flag] ?? $flag)) . ': a person checks';
        $checks[] = 'a person accepts this triage; nothing on the ticket changes by it';
        return ['area' => $area, 'area_name' => $areas[$area][0], 'tier' => $tier, 'territory' => $b, 'flag' => $flag, 'to' => $areas[$area][1], 'to_name' => $areas[$area][2], 'checks' => $checks];
    }
```

### proposedBefore (added, after dismissedBefore)
```php
    /** Has this step ever proposed on this ticket (open, accepted or dismissed)? A triage is proposed once. */
    private static function proposedBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }   // unreadable: propose nothing
    }
```

### accept (changed)
```php
    /** Accept a proposal: a move made as the person who accepts (through its gate), or a brief's parts applied as their Edit (History kept, only where still empty); a Sales triage is recorded as the person's, the ticket left as it is. */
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
        if ($r['step'] === 'triage-sales') {   // the triage becomes the accepting person's, in the logbook; no field, owner, priority or money is touched
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to triage.');
            $settle();
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . (int) $r['task_id'] . ' Sales triage accepted (run #' . $rid . '): ' . (string) ($p['area_name'] ?? '') . ', Tier ' . (int) ($p['tier'] ?? 2) . ', to the ' . (string) ($p['to_name'] ?? '') . '; checks: ' . implode('; ', (array) ($p['checks'] ?? [])), 0, 900), $who, '', $tz);
            return 'Accepted: the triage is recorded as yours (' . (string) ($p['area_name'] ?? '') . ', Tier ' . (int) ($p['tier'] ?? 2) . '). Nothing on the ticket changed.';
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
// tools/team-tests/team-sales-db.php — the Sales Director's triage-sales step (agent 38): its rule unchanged, its code rule, and,
// ON STAGING ONLY, against a database: it makes its own tickets on gauge area:sales-test, proposes, accepts, and withdraws
// them at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-sales-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (team-agents-rules.md row 38): nothing here may differ
$k = 'triage-sales';
check('rule: role sales-director, action team.triage-sales, Manager, no department', TeamRunner::STEPS[$k][0] === 'sales-director' && TeamRunner::STEPS[$k][2] === 'team.triage-sales' && TeamRunner::STEPS[$k][3] === ['min' => 'manager', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT[$k])) === ['propose'] && count(TeamRunner::STEP_AT[$k]) === 4);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS[$k] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI[$k]) && TeamRunner::route($k, false) === 'none');
check('built: named in BUILT', TeamRunner::built($k));

// the code rule, without a database
$a = TeamRunner::salesTriageFrom('A business wants help to claim its listing', []);
check('words: a claim is onboarding, to the Merchant Onboarding Specialists', ($a['area'] ?? '') === 'onboarding' && ($a['to'] ?? '') === 'growth');
$a = TeamRunner::salesTriageFrom('Win back businesses that churned last month', []);
check('words: churn is retention, to Partnerships & Retention', ($a['area'] ?? '') === 'retention' && ($a['to'] ?? '') === 'partnerships');
check('words: a lead is leads', (TeamRunner::salesTriageFrom('A new lead from the contact form', [])['area'] ?? '') === 'leads');
check('targets first: lib:Partners is partnerships', (TeamRunner::salesTriageFrom('Fix this', ['lib:Partners'])['area'] ?? '') === 'partnerships');
check('nothing settles it: no proposal', TeamRunner::salesTriageFrom('Tidy the spacing', []) === null);
$a = TeamRunner::salesTriageFrom('A lead asks about a refund', []);
check('money words: a flag and the CFO\'s review, never Tier 5 by words', ($a['flag'] ?? '') === 'money' && ($a['tier'] ?? 0) === 2 && str_contains(implode(' ', $a['checks'] ?? []), 'CFO'));
$a = TeamRunner::salesTriageFrom('Partner onboarding', ['lib:Orders', 'lib:Claims']);
check('touches money: Tier 5, a Founder ruling', ($a['tier'] ?? 0) === 5 && ($a['territory'] ?? '') === 'money');

if (!Staging::here()) { echo "SKIP: the database part is staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'sales-tests'; $made = [];

$s = GaugeTasks::add($pdo, 'area:sales-test', 'Sales test: help a business claim its listing on /claim ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $s;
$t = GaugeTasks::task($pdo, $s);
check('lane: a /claim ticket is the Sales Director\'s', TeamRoster::lane($pdo, $t) === 'sales-director');
check('applies: admitted at Planning in the Sales lane', TeamRunner::applies($pdo, $k, $t));

$o = GaugeTasks::add($pdo, 'area:sales-test', 'Sales test: tidy the FAQ wording ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
check('applies: not a ticket outside the Sales lane', !TeamRunner::applies($pdo, $k, GaugeTasks::task($pdo, $o)));

$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $s]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $s)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$s]);

$d = TeamRoster::doer($pdo, 'sales-director', TeamRunner::STEPS[$k][2], TeamRunner::STEPS[$k][3]);
if (!$d || !TeamRoster::can($d[0], TeamRunner::STEPS[$k][2], TeamRunner::STEPS[$k][3])[0]) {
    echo "SKIP: the Sales Director (or a role above it) has no level for team.triage-sales here yet\n";
} else {
    $before = GaugeTasks::task($pdo, $s);
    TeamRunner::run($pdo, $before, $k, $d[0]);
    $q = $pdo->prepare('SELECT * FROM team_runs WHERE task_id = ? AND step = ? ORDER BY id DESC LIMIT 1'); $q->execute([$s, $k]); $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    check('run: a proposal, never done', ($r['state'] ?? '') === 'proposed');
    check('run: it cost $0', (int) ($r['cost_micros'] ?? -1) === 0);
    check('run: proposes onboarding', (json_decode((string) ($r['proposal'] ?? ''), true)['area'] ?? '') === 'onboarding');
    check('applies: not twice while its proposal is open', !TeamRunner::applies($pdo, $k, GaugeTasks::task($pdo, $s)));
    $undone = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undone = true; }
    check('undo: a proposal has nothing to undo', $undone);
    TeamRunner::accept($pdo, (int) $r['id'], $who);
    $after = GaugeTasks::task($pdo, $s);
    check('accept: the ticket\'s words, owner, priority and stage unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner'] && $after['priority'] === $before['priority'] && $after['stage'] === $before['stage']);
    check('accept: settled', TeamRunner::get($pdo, (int) $r['id'])['settled_at'] !== null);
    check('applies: never again once triaged', !TeamRunner::applies($pdo, $k, $after));
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'sales-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Sales Director's triage do to my Sales tickets?
When a Work ticket at Planning falls in the Sales lane (leads, onboarding, partnerships or retention), the Sales Director suggests a triage once. The triage covers which of those four areas the ticket is, its tier, which specialists it goes to (Merchant Onboarding, or Partnerships & Retention), and the checks to make, such as the business's claim, the zero-commission commitment, or the CFO's review when money comes up. It is only a suggestion on the ticket's runs. Nothing on the ticket changes until you press Accept. Accepting records the triage as yours in the logbook and still leaves the ticket's words, owner, priority and stage exactly as they were. Press Dismiss if it's wrong. It never takes a ticket someone has, never touches money and costs nothing.

## release.json
```json
{
  "ticket": "Agent online 38 (wave 4): Sales Director (14), triage-sales",
  "title": "The Sales Director proposes a triage for Sales lane tickets",
  "why": "Row 38 of team-agents-rules.md, already in the approved rules (STEPS, STEP_AT, STEP_COST_MICROS): this release adds only the step's code and names it in BUILT, so the decision tree's fingerprint stays and no new Founder press is needed.",
  "changes": [
    {"what": "BUILT names triage-sales", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): a Work ticket at Planning in the Sales lane, triaged once", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): logs a triage proposal through self::log (proposes at every ceiling, $0, code only)", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): records the accepted triage in the logbook as the person's; the ticket is left unchanged", "where": "app/lib/TeamRunner.php"},
    {"what": "salesTriageFor, salesTriageFrom, proposedBefore added (reading only)", "where": "app/lib/TeamRunner.php"},
    {"what": "Test of the rule, the code rule and the proposal flow on staging", "where": "tools/team-tests/team-sales-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "ruleData() unchanged byte for byte. No migration, no new UPDATE or DELETE, no outside call. The Sales Director's Permissions level (Manager, no department) and its Works words are set by the session; until then the step is skipped or refused. undo() is unchanged: the step only proposes."
}
```

## Not verified
- Nothing was run. The test, the fingerprint (it should stay as it is) and the zip check are for the session.
- `GaugeTasks::BOUNDARIES` may lack a 'mission' key. The code falls back to the key's own name.
- It assumes a new ticket starts at the 'planning' stage, which the PM test implies but does not show.
- It does not show whether a ControlLog line appears in the ticket's own History view.
- The area word lists are this draft's reading of the mandate, for a person to check.