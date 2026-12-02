Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'tier4-eng'];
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
        if ($step === 'tier4-eng') return $tk === 'work' && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-eng') && self::tier4EngFor($pdo, $t) !== null;   // one review per ticket: open, accepted or dismissed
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
            if ($step === 'tier4-eng') {   // proposes at every ceiling (STEP_AT): code only, $0, reading only; a person accepts
                $v = self::tier4EngFor($pdo, $t); if (!$v) return '';
                $n = count($v['prior']);
                return self::log($pdo, $role, $id, $step, 'what it touches, its decisions and the Founder\'s earlier rulings' . self::laneSeen($pdo, $t),
                    'Proposed: the Tier 4 review (' . implode(', ', $v['territories']) . '); Prior Ruling Check: ' . count($v['adrs']) . ' decision' . (count($v['adrs']) === 1 ? '' : 's') . ' attached, ' . $n . ' earlier ruling' . ($n === 1 ? '' : 's') . ' in its territory',
                    'proposed', '', $v, 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### tier4EngFrom (added, after dismissedBefore)
```php
    /** tier4EngFor's rule, without the database: each target's territory (touches), the CTO's three (data, address, privacy) apart from the others. */
    public static function tier4EngFrom(array $targets): array
    {
        $out = ['eng' => [], 'others' => []];
        foreach ($targets as $tg) {
            $b = self::touches([(string) $tg]); if ($b === '') continue;
            $out[in_array($b, ['data', 'address', 'privacy'], true) ? 'eng' : 'others'][$b][] = (string) $tg;
        }
        return $out;
    }
```

### tier4EngFor (added, after tier4EngFrom)
```php
    /**
     * The CTO's Tier 4 review (role 5, the tier4-eng step) of an open Work ticket in the IT Manager's lane whose targets touch
     * data, an address or privacy (decisions/0180 §4: by what it touches, never by words alone), with the Prior Ruling Check:
     * the decisions attached and the Founder's earlier rulings in the same territory. The proposal, or null. Reading only.
     */
    public static function tier4EngFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        try { if (TeamRoster::lane($pdo, $t) !== 'it-manager') return null; $by = self::tier4EngFrom(TeamRoster::ticketTargets($t)); } catch (Throwable $x) { return null; }
        if (!$by['eng']) return null;
        $id = (int) $t['id']; $terrs = array_keys($by['eng']); $adrs = [];
        try { $all = GaugeTasks::decisions(); foreach (GaugeTasks::adrs($pdo, $id) as $a) if ($a['adr'] !== 'none') $adrs[] = $a['adr'] . ' (' . ($all[$a['adr']]['title'] ?? 'not in the list') . ')'; } catch (Throwable $x) {}
        $prior = self::priorRulings($pdo, $terrs, $id);
        $ask = ['data' => 'Data: does it only add (Tier 2), or does it update, delete, drop, rename, truncate or alter a column? Each such statement is named with its way back',
            'address' => 'Addresses: every route, redirect, short code or domain it changes still answers or redirects; no public address turns into a 404',
            'privacy' => 'Privacy: no personal record (accounts, staff logins, messages, contacts) is shown, copied or sent anywhere new; test accounts stay apart'];
        $checks = [];
        foreach ($terrs as $b) $checks[] = $ask[$b] . ' (touches ' . implode(', ', array_slice($by['eng'][$b], 0, 4)) . ')';
        $rests = array_merge($adrs, array_map(fn ($p) => 'the Founder\'s ruling on task #' . $p['id'] . ' (' . $p['what'] . ')', $prior));
        $checks[] = 'Prior Ruling Check: ' . ($rests ? 'it keeps to ' . implode('; ', $rests) . '. If it would contradict one, it is a Founder ruling (Tier 5), not this review'
            : 'no decision attached and no earlier Founder ruling in this territory on record. If the review can\'t rest on one, it goes to the Founder (Tier 5)');
        foreach ($by['others'] as $b => $x) $checks[] = 'It also touches ' . (GaugeTasks::BOUNDARIES[$b] ?? $b) . ': not this review\'s; that territory\'s own review looks at it';
        return ['territories' => $terrs, 'touches' => array_merge(...array_values($by['eng'])), 'checks' => $checks, 'adrs' => $adrs, 'prior' => $prior];
    }
```

### priorRulings (added, after tier4EngFor)
```php
    /**
     * The Founder's earlier rulings in these territories, newest first (at most 5), for the Prior Ruling Check.
     * ASSUMPTION (not shown in the attached files; the session checks it): a Resolution ticket the Founder answered has
     * cleared_at set and undone_at NULL, and GaugeTasks::brief()'s 'boundary' holds a TERRITORIES key (briefDraft reads it
     * through GaugeTasks::BOUNDARIES, as audit() does with a territory key).
     */
    private static function priorRulings(PDO $pdo, array $terrs, int $self): array
    {
        $out = [];
        try {
            $st = $pdo->prepare("SELECT id, what FROM control_gauge_tasks WHERE ticket = 'resolution' AND id <> ? AND cleared_at IS NOT NULL AND undone_at IS NULL ORDER BY id DESC LIMIT 200");
            $st->execute([$self]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $b = (string) ((GaugeTasks::brief($pdo, (int) $r['id']) ?? [])['boundary'] ?? '');
                if (in_array($b, $terrs, true)) $out[] = ['id' => (int) $r['id'], 'territory' => $b, 'what' => mb_substr((string) $r['what'], 0, 120)];
                if (count($out) >= 5) break;
            }
        } catch (Throwable $x) {}
        return $out;
    }
```

### proposedBefore (added, after priorRulings)
```php
    /** Did this step ever propose on this ticket (open, accepted or dismissed)? The Tier 4 review is proposed once per ticket. */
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
        if ($r['step'] === 'tier4-eng') {   // the review goes to the logbook as the accepting person's; nothing on the ticket is written over
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to review.');
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . (int) $r['task_id'] . ' Tier 4 review accepted (' . implode(', ', (array) ($p['territories'] ?? [])) . ', run #' . $rid . '): ' . implode(' · ', (array) ($p['checks'] ?? [])), 0, 1000),
                $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', '', $tz);
            $settle();
            return 'Accepted: the Tier 4 review and its Prior Ruling Check are in the logbook under the ticket\'s number. The ticket itself is unchanged.';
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
// tools/team-tests/team-cto-db.php — the CTO's tier4-eng step (agent 31) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cto-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cto-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rule, as team-agents-rules.md row 31 has it (no database)
$s = TeamRunner::STEPS['tier4-eng'] ?? [];
check('rule: role cto, action team.tier4-eng, Executive, no department', ($s[0] ?? '') === 'cto' && ($s[2] ?? '') === 'team.tier4-eng' && ($s[3] ?? []) === ['min' => 'executive', 'depts' => []]);
$at = TeamRunner::STEP_AT['tier4-eng'] ?? [];
check('rule: proposes at every ceiling', count($at) === count(TeamRunner::CEILINGS) && array_values(array_unique($at)) === ['propose']);
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['tier4-eng'] ?? -1) === 0);
check('rule: code only, no paid AI', !isset(TeamRunner::STEP_AI['tier4-eng']) && TeamRunner::route('tier4-eng', true) === 'code');
check('built, and BUILT is not a rule', TeamRunner::built('tier4-eng') && !array_key_exists('built', TeamRunner::ruleData()));
$f = TeamRunner::tier4EngFrom(['table:users', 'table:short_codes', 'path:/order.php', 'path:/faq.php']);
check('territories: privacy and address are its own', isset($f['eng']['privacy'], $f['eng']['address']) && !isset($f['eng']['money']));
check('territories: money is another review\'s', isset($f['others']['money']));
check('territories: the FAQ touches none', TeamRunner::tier4EngFrom(['path:/faq.php']) === ['eng' => [], 'others' => []]);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cto-tests'; $made = [];
$add = function (string $what) use ($pdo, $who, &$made): int { $id = GaugeTasks::add($pdo, 'area:cto-test', $what . ' ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $id; return $id; };

// a data change in the IT Manager's lane
$d = $add('CTO test: change app/lib/StagingPublish.php');
$td = GaugeTasks::task($pdo, $d);
check('lane: the IT Manager\'s', TeamRoster::lane($pdo, $td) === 'it-manager');
$v = TeamRunner::tier4EngFor($pdo, $td);
check('review: data', ($v['territories'] ?? []) === ['data']);
check('review: one Prior Ruling Check line', count(array_filter($v['checks'] ?? [], fn ($c) => str_starts_with($c, 'Prior Ruling Check: '))) === 1);
check('review: prior rulings read as a list', is_array($v['prior'] ?? null) && count($v['prior']) <= 5);
check('applies: it has work here', TeamRunner::applies($pdo, 'tier4-eng', $td));

// a privacy change
$p = $add('CTO test: change app/lib/Auth.php');
check('review: privacy', (TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $p))['territories'] ?? []) === ['privacy']);

// not its review: money only, or nothing high-risk
$m = $add('CTO test: change app/lib/Billing.php');
check('money only: no CTO review', TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $m)) === null);
$w = $add('CTO test: wording on a dashboard label');
check('nothing high-risk: no review', TeamRunner::tier4EngFor($pdo, GaugeTasks::task($pdo, $w)) === null && !TeamRunner::applies($pdo, 'tier4-eng', GaugeTasks::task($pdo, $w)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $p]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $p)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$p]);

// a run, when the CTO's level allows it here (the session sets it)
$cto = TeamRoster::bySlug($pdo, 'cto');
if (!$cto || !TeamRoster::can($cto, 'team.tier4-eng', TeamRunner::STEPS['tier4-eng'][3])[0]) {
    echo "SKIP: the CTO has no level allowing team.tier4-eng here: run, Undo and Accept not checked\n";
} else {
    $before = GaugeTasks::task($pdo, $d);
    TeamRunner::run($pdo, $before, 'tier4-eng', $cto);
    $r = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    check('run: a proposal, never done', ($r['step'] ?? '') === 'tier4-eng' && ($r['state'] ?? '') === 'proposed' && ($r['undo_data'] ?? null) === null && (int) ($r['cost_micros'] ?? -1) === 0);
    $after = GaugeTasks::task($pdo, $d);
    check('run: the ticket is unchanged (owner, priority, stage)', [$after['owner'], $after['priority'], $after['stage']] === [$before['owner'], $before['priority'], $before['stage']]);
    check('applies: no second proposal', !TeamRunner::applies($pdo, 'tier4-eng', $after));
    $refused = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $refused = true; }
    check('undo: a proposal has nothing to undo', $refused);
    $msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
    $done = GaugeTasks::task($pdo, $d);
    check('accept: settled, ticket still unchanged', str_starts_with($msg, 'Accepted') && (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null && $done['owner'] === $before['owner'] && $done['stage'] === $before['stage']);
    $again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cto-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What is the CTO's "Tier 4 review" suggestion on my ticket?
When a Work ticket in the IT Manager's lane names something that touches data (a migration, the database tools), a public address (routes, redirects, short codes, domains) or privacy (accounts, logins, messages), the Chief Technology Officer agent suggests a Tier 4 review. It lists the checks for each area it touches, and the Prior Ruling Check: the decisions attached to the ticket and any earlier Founder rulings in that area, so the change keeps to them. If it would go against one, it goes to the Founder instead. It is only a suggestion. It never takes your ticket, changes its words, owner, priority or stage, and it costs nothing. Press Accept and the review goes into the logbook under the ticket's number, in your name. Press Dismiss and nothing changes. It suggests once per ticket.

## release.json
```json
{
  "ticket": "Agent online 31 (wave 4): Chief Technology Officer (5), step tier4-eng",
  "title": "The CTO proposes the Tier 4 review of a data, address or privacy change in the IT Manager's lane",
  "why": "Row 31 of handoffs/team-agents-rules.md, already in TeamRunner's rules (STEPS, STEP_AT, STEP_COST_MICROS) under the Founder's one approval. This adds only the step's code and names it in BUILT, so ruleData() and the fingerprint are unchanged.",
  "changes": [
    {"what": "BUILT names tier4-eng", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): tier4-eng has work on an open Work ticket in the IT Manager's lane whose targets touch data, address or privacy, once per ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): logs the review as a proposal (code only, $0, no Undo needed: it changes nothing)", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): writes the accepted review to the logbook as the accepting person's; the ticket is not edited", "where": "app/lib/TeamRunner.php"},
    {"what": "Added tier4EngFrom, tier4EngFor, priorRulings (the Prior Ruling Check), proposedBefore", "where": "app/lib/TeamRunner.php"},
    {"what": "Database test on staging", "where": "tools/team-tests/team-cto-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run, not tested, not zip-checked. No migration, no new SQL UPDATE or DELETE, no rule change. The CTO's Permissions level (Executive, no department) and its Works words are set by the session. Prior Ruling Check assumes a ruled Resolution has cleared_at set and its brief's boundary is a territory key (marked in the code)."
}
```

## Not verified
- None of this was run: the PHP lint, the test file, the zip check and a fingerprint comparison against #346 are all for the session.
- The assumptions in priorRulings: what marks a ruled Resolution, and that its brief's boundary is a territory key.
- That TeamRoster::lane() and ticketTargets() route the test tickets (StagingPublish, Auth) to it-manager on staging's data.
- That ControlLog::add accepts a line of up to 1000 characters.
- The role `cto` exists on staging's roster with a level that allows team.tier4-eng. Until it does, the run checks SKIP.