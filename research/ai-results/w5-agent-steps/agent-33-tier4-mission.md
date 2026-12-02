Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'tier4-mission'];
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
        // the CMO's Tier 4 review (team-agents-rules.md row 33): once per ticket, whether it was accepted or dismissed
        if ($step === 'tier4-mission') return $tk === 'work' && !self::reviewedBefore($pdo, (int) $t['id'], 'tier4-mission') && self::tier4MissionFor($pdo, $t) !== null;
        return false;
    }
```

### tier4MissionFor (added, after dismissedBefore)
```php
    /**
     * The Chief Marketing Officer's Tier 4 review (role 7; step tier4-mission; team-agents-rules.md row 33; decisions/0180 §4,
     * item 6, the mission), in code from our own records only ($0, no AI): an open Work ticket before Confirmation, in the
     * Marketing, Editorial or Sales lane (TeamRoster::lane), whose targets touch a high-risk territory or whose words flag one or
     * the mission. Returns [lane, territory, flag, mission, adrs, rulings, lines] with the Prior Ruling Check, or null.
     */
    public static function tier4MissionFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        if (!in_array((string) ($t['stage'] ?? ''), ['planning', 'building', 'implementation'], true)) return null;
        try { $lane = TeamRoster::lane($pdo, $t); } catch (Throwable $x) { return null; }
        if (!in_array($lane, ['marketing-director', 'editorial-director', 'sales-director'], true)) return null;
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
        [, $terr, $flag] = self::tier($text, TeamRoster::ticketTargets($t));
        $mission = (bool) preg_match(self::TIER5_WORDS['mission'], $text);
        if ($terr === '' && $flag === '' && !$mission) return null;   // touches no territory and names no mission: Tiers 1 to 3, not a Tier 4 review
        $area = $terr !== '' ? $terr : ($mission ? 'mission' : $flag);
        $adrs = array_values(array_map(fn ($a) => (string) $a['adr'], array_filter(GaugeTasks::adrs($pdo, (int) $t['id']), fn ($a) => $a['adr'] !== 'none')));
        $rulings = self::priorRulings($pdo, (int) $t['id'], $area);
        $name = fn (string $b) => lcfirst((string) (GaugeTasks::BOUNDARIES[$b] ?? ($b === 'mission' ? 'the mission' : $b)));
        $lines = ['Lane: ' . TeamRoster::laneName($pdo, $lane),
            $terr !== '' ? 'Touches: ' . $name($terr) . ' (by what it names)' : 'Words suggest ' . $name($flag !== '' ? $flag : 'mission') . ': a person checks',
            'Against the mission: ' . ($mission ? 'it names the mission or commission; check it keeps the zero-commission commitment' : 'check its message still fits the mission'),
            'Prior Ruling Check: ' . ($rulings ? implode('; ', array_map(fn ($r) => 'task #' . $r['id'] . ' (' . $r['what'] . ')', $rulings)) : 'no earlier Founder ruling found on ' . $name($area))
                . '; decisions attached: ' . ($adrs ? implode(', ', $adrs) : 'none'),
            'If it goes against a prior ruling or needs a rule change: Tier 5, a Founder ruling'];
        return ['lane' => $lane, 'territory' => $terr, 'flag' => $flag, 'mission' => $mission, 'adrs' => $adrs, 'rulings' => $rulings, 'lines' => $lines];
    }

    /**
     * Earlier Founder rulings on the same area (the Prior Ruling Check): answered Resolution tickets whose boundary is it or whose
     * words flag it, newest first, at most 5. [{id, what}].
     * ASSUMPTION (not seen in the attached files): GaugeTasks::queue() rows carry 'state' with 'done' for an answered ticket,
     * as pick() reads it, and include done ones; GaugeTasks::brief()'s 'boundary' holds a territory key, as briefDraft() reads it.
     */
    private static function priorRulings(PDO $pdo, int $task, string $area): array
    {
        $re = self::TIER5_WORDS[$area] ?? null; $out = [];
        try { $q = GaugeTasks::queue($pdo); } catch (Throwable $x) { return []; }
        usort($q, fn ($a, $b) => (int) $b['id'] <=> (int) $a['id']);
        foreach ($q as $r) {
            if ((string) ($r['ticket'] ?? '') !== 'resolution' || (string) ($r['state'] ?? '') !== 'done' || (int) $r['id'] === $task) continue;
            $hit = $re !== null && preg_match($re, (string) $r['what'] . ' ' . (string) $r['why']);
            if (!$hit) { $b = GaugeTasks::brief($pdo, (int) $r['id']) ?? []; $hit = (string) ($b['boundary'] ?? '') === $area; }
            if ($hit) $out[] = ['id' => (int) $r['id'], 'what' => mb_substr((string) $r['what'], 0, 80)];
            if (count($out) >= 5) break;
        }
        return $out;
    }

    /** Has this step proposed on this ticket before (open, accepted or dismissed)? One review per ticket. */
    private static function reviewedBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }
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
            if ($step === 'tier4-mission') {   // proposes at every ceiling (STEP_AT); code only, $0; it writes nothing on the ticket
                if (self::mode($pdo, $step) !== 'propose') return '';
                $r = self::tier4MissionFor($pdo, $t); if (!$r) return '';
                $n = count($r['rulings']);
                return self::log($pdo, $role, $id, $step, 'its lane, what it touches, the mission and earlier Founder rulings' . self::laneSeen($pdo, $t),
                    'Proposed: a Tier 4 review against the mission (Prior Ruling Check: ' . ($n ? $n . ' earlier ruling' . ($n === 1 ? '' : 's') : 'none found') . ')', 'proposed', '',
                    ['review' => $r['lines'], 'territory' => $r['territory'] !== '' ? $r['territory'] : $r['flag'], 'mission' => $r['mission'], 'rulings' => array_column($r['rulings'], 'id'), 'adrs' => $r['adrs']],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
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
        if ($r['step'] === 'tier4-mission') {   // the review is recorded as the accepting person's, in the logbook; the ticket itself is untouched
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to review.');
            $settle();
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' Tier 4 review against the mission accepted (Chief Marketing Officer, run #' . $rid . '): ' . mb_substr(implode(' · ', array_map('strval', (array) ($p['review'] ?? []))), 0, 300), $who, '', $tz);
            return 'Accepted: the Chief Marketing Officer\'s Tier 4 review is in the logbook. Nothing on the ticket changed.';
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
// tools/team-tests/team-cmo-db.php — the Chief Marketing Officer's tier4-mission step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:cmo-test, runs the step with an in-memory CMO row (the roster isn't changed),
// accepts its proposal, and withdraws the tickets at the end. It never switches the runner, never touches the ceiling or
// the tree, and makes no outside call or payment. Its runs stay in team_runs, marked accepted (no DELETE).
// Run on staging: php tools/team-tests/team-cmo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

if (!Staging::here()) { echo "SKIP: staging only (this is not staging)\nALL PASS\n"; exit(0); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cmo-tests'; $made = [];

// the rule stays as the Founder approved it
$rd = TeamRunner::ruleData();
check('rule: cmo asks team.tier4-mission at Executive, no department', ($rd['steps']['tier4-mission'] ?? null) === ['cmo', 'team.tier4-mission', ['min' => 'executive', 'depts' => []]]);
check('rule: proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['tier4-mission'])) === ['propose'] && count(TeamRunner::STEP_AT['tier4-mission']) === 4);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['tier4-mission'] === 0);
check('rule: not in STEP_AI (code only)', !isset(TeamRunner::STEP_AI['tier4-mission']) && TeamRunner::route('tier4-mission', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-mission'));

// a Marketing lane change that names the commission: a review with its Prior Ruling Check
$a = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test campaign: zero-commission banner ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$ta = GaugeTasks::task($pdo, $a);
$r = TeamRunner::tier4MissionFor($pdo, $ta);
check('review: a Marketing lane change naming the commission', $r !== null && $r['lane'] === 'marketing-director' && $r['mission'] === true);
check('review: carries the Prior Ruling Check', $r !== null && (bool) array_filter($r['lines'], fn ($l) => str_starts_with($l, 'Prior Ruling Check')));
check('review: says a conflict goes to Tier 5', $r !== null && (bool) array_filter($r['lines'], fn ($l) => str_contains($l, 'Tier 5')));
check('applies: it has work on it', TeamRunner::applies($pdo, 'tier4-mission', $ta));

// a Marketing change touching no territory, and a mission word outside the three lanes: no review
$b = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test campaign colours ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('review: none when it touches no territory', TeamRunner::tier4MissionFor($pdo, GaugeTasks::task($pdo, $b)) === null);
$c = GaugeTasks::add($pdo, 'area:cmo-test', 'CMO test commission note ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c;
check('review: none outside Marketing, Editorial and Sales', TeamRunner::tier4MissionFor($pdo, GaugeTasks::task($pdo, $c)) === null);

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// run as the CMO at its Executive level (an in-memory row: the roster's level is set by the session, not here)
$role = ['status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => ''] + (TeamRoster::bySlug($pdo, 'cmo') ?: ['slug' => 'cmo', 'name' => 'Chief Marketing Officer', 'reports_to' => '']);
$before = GaugeTasks::task($pdo, $a);
TeamRunner::run($pdo, $before, 'tier4-mission', $role);
$run = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: proposes, never acts', ($run['state'] ?? '') === 'proposed' && ($run['undo_data'] ?? null) === null && ($run['step'] ?? '') === 'tier4-mission');
$p = json_decode((string) ($run['proposal'] ?? ''), true) ?: [];
check('run: the proposal holds the review', !empty($p['review']) && is_array($p['rulings'] ?? null));
check('run: costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
$mid = GaugeTasks::task($pdo, $a);
check('run: the ticket is untouched by the proposal', [$mid['what'], $mid['why'], $mid['owner'], $mid['stage']] === [$before['what'], $before['why'], $before['owner'], $before['stage']]);
check('applies: never a second review on the same ticket', !TeamRunner::applies($pdo, 'tier4-mission', $mid));

if (!empty($run['id'])) {
    $u = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $u = true; }
    check('undo: a proposal has nothing to undo', $u);
    TeamRunner::accept($pdo, (int) $run['id'], $who);
    $after = GaugeTasks::task($pdo, $a);
    check('accept: settles it', (TeamRunner::get($pdo, (int) $run['id'])['settled_at'] ?? null) !== null);
    check('accept: words, owner, stage and priority as they were', [$after['what'], $after['why'], $after['owner'], $after['stage'], $after['priority']] === [$before['what'], $before['why'], $before['owner'], $before['stage'], $before['priority']]);
    $again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
    check('applies: still no second review once accepted', !TeamRunner::applies($pdo, 'tier4-mission', $after));
} else check('run: a run was logged', false);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cmo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Chief Marketing Officer's "Tier 4 review against the mission" on my ticket mean?
When a Work ticket in the Marketing, Editorial or Sales lane touches a high-risk area or mentions the mission or commission, the Chief Marketing Officer agent proposes a short review on it. The review names the lane and what the change touches. It asks you to check the change keeps our zero-commission commitment. It also runs a Prior Ruling Check: earlier Founder rulings on the same area, and the decisions attached to the ticket. It is only a suggestion and changes nothing on your ticket. If you press Accept, the review is written to the logbook in your name. If you press Dismiss, it is kept and marked dismissed. Either way it isn't proposed again on that ticket. If the change goes against an earlier ruling or needs a rule change, it becomes a Founder ruling (Tier 5). The agent never takes a ticket a person has, never edits your words and never moves money. It costs nothing to run.

## release.json
```json
{
  "ticket": "Agent online 33 (wave 4): Chief Marketing Officer (7), step tier4-mission",
  "title": "Chief Marketing Officer: proposes the Tier 4 review against the mission, with the Prior Ruling Check",
  "why": "team-agents-rules.md row 33: the CMO proposes the Tier 4 review of a marketing, editorial or sales change against the mission, with the Prior Ruling Check, at every ceiling. Its rule entries are already live and approved; this adds only its code, so the fingerprint stays.",
  "changes": [
    {"what": "BUILT names tier4-mission", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "applies(): a Work ticket in the Marketing, Editorial or Sales lane that touches a territory or names the mission, reviewed once", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "tier4MissionFor(), priorRulings(), reviewedBefore(): the review and its Prior Ruling Check from our own records, $0", "where": "app/lib/TeamRunner.php (after dismissedBefore)"},
    {"what": "run(): logs a proposal only, through self::log, never acts", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "accept(): settles it and records the review in the logbook as the accepting person's; the ticket is untouched", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "Database test, staging only", "where": "tools/team-tests/team-cmo-db.php"},
    {"what": "FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "Nothing in ruleData() changes (STEPS, STEP_AT, STEP_COST_MICROS, STEP_AI, AGENTS_API_LIVE, STALL_DAYS, TERRITORIES, TIER1, TIER5_WORDS, CEILINGS, REACH byte for byte); the fingerprint must equal the live one. No migration, no new UPDATE or DELETE, no outside service or paid AI. The cmo role's Executive level and Works words are set by the session, per the Founder's ruling of 2026-11-28. undo() is unchanged: this step only proposes, so undo() already refuses its runs."
}
```

## Not verified
- None of this was run: not php -l, not the test, not the zip check.
- Assumption: GaugeTasks::queue() rows carry 'state' = 'done' for an answered Resolution ticket and include done tickets.
- The fingerprint has not been compared with the live 6bb0fdf81313c33b… value.
- TeamRoster::lane routing of the test tickets (on the word "campaign") has not been seen on staging data.
- The test leaves its accepted runs in team_runs, and they count in the Building evidence.