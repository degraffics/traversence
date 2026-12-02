Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'triage-marketing'];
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
        // the Marketing Director (agent 37): one triage proposal per Work ticket in its lane (open, accepted or dismissed, it isn't asked again)
        if ($step === 'triage-marketing') return $tk === 'work' && !self::marketingTriaged($pdo, (int) $t['id']) && self::marketingTriageFor($pdo, $t) !== null;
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
            if ($step === 'triage-marketing') {   // proposes at every ceiling (STEP_AT), code only and $0: it writes nothing on the ticket; a person accepts
                $g = self::marketingTriageFor($pdo, $t); if (!$g) return '';
                return self::log($pdo, $role, $id, $step, 'its words and what it names' . self::laneSeen($pdo, $t), 'Proposed triage: ' . self::marketingTriageLine($g), 'proposed', '', ['triage' => $g],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### marketingTriageFor (added, after sequenceFrom)
```php
    /**
     * The Marketing Director's triage (agent 37; decisions/0180 §5, role 13): for an open Work ticket in the Marketing lane
     * (TeamRoster::lane), from its own record, in code ($0, no outside service, no AI). null when it isn't one, or code doesn't
     * settle it (then nothing is proposed). Never a Resolution (a Founder ruling) and never an Audit ticket.
     */
    public static function marketingTriageFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        try { if (TeamRoster::lane($pdo, $t) !== 'marketing-director') return null; $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) { return null; }
        if (self::route('triage-marketing', true) !== 'code') return null;   // STEP_AI holds no entry: code only
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        return self::marketingTriageFrom($text, $tg);
    }
```

### marketingTriageFrom (added, after marketingTriageFor)
```php
    /**
     * marketingTriageFor's rule, without the database: its tier by what it touches (tier()), the specialists it goes to (brand
     * and campaigns: Brand & Campaign Strategists; SEO, taxonomy and funnels: SEO, Taxonomy & Funnel Analysts), and the checks
     * they record. [tier, territory, flag, to, checks, reasoning].
     */
    public static function marketingTriageFrom(string $text, array $targets): array
    {
        [$tier, $terr, $flag] = self::tier($text, $targets);
        $to = []; $checks = [];
        if (preg_match('/\b(brand|brand drift|campaigns?)\b/i', $text)) { $to[] = 'brand-strategists'; $checks[] = 'within the zero-commission commitment'; }
        if (preg_match('/\b(seo|taxonom(y|ies)|funnels?)\b/i', $text)) { $to[] = 'seo-analysts'; $checks[] = 'from privacy-safe counts only: no person named'; }
        if ($terr !== '') $checks[] = 'a Founder ruling (Tier 5): it touches ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$terr] ?? $terr));
        elseif ($flag !== '') $checks[] = 'a person checks ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$flag] ?? $flag)) . ' (its words suggest it)';
        $checks[] = 'one clear next action';
        return ['tier' => $tier, 'territory' => $terr, 'flag' => $flag, 'to' => $to, 'checks' => $checks, 'reasoning' => 'code ($0)'];
    }
```

### marketingTriageLine (added, after marketingTriageFrom)
```php
    /** A triage in words, for the run log and the logbook. */
    public static function marketingTriageLine(array $g): string
    {
        $names = ['brand-strategists' => 'Brand & Campaign Strategists', 'seo-analysts' => 'SEO, Taxonomy & Funnel Analysts'];
        $to = array_map(fn ($s) => $names[$s] ?? (string) $s, (array) ($g['to'] ?? []));
        return 'Tier ' . (int) ($g['tier'] ?? 2) . '; to ' . ($to ? implode(' and ', $to) : 'the Marketing Director') . '; checks: ' . implode('; ', array_map('strval', (array) ($g['checks'] ?? [])));
    }
```

### marketingTriaged (added, after marketingTriageLine)
```php
    /** Was a Marketing triage ever proposed on this ticket (open, accepted or dismissed)? One per ticket; unreadable counts as yes. */
    private static function marketingTriaged(PDO $pdo, int $task): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'triage-marketing' AND state = 'proposed' LIMIT 1"); $st->execute([$task]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }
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
        if ($r['step'] === 'triage-marketing') {   // recorded in the logbook as the accepting person's: no field of the ticket is written, no owner taken, no money moved
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to triage.');
            // assumption: the ticket's History lists the logbook's "Task #<id>" lines, as the stall step's accepted question relies on
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' triage accepted (system · Marketing Director, run #' . $rid . '): ' . self::marketingTriageLine((array) ($p['triage'] ?? [])), $who, '', $tz);
            $settle();
            return 'Accepted: the Marketing Director\'s triage is recorded in the logbook. The ticket\'s own words, owner and priority are as they were.';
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
// tools/team-tests/team-marketing-db.php — the Marketing Director's triage-marketing step (agent 37) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:mkt-test, runs the step with a role row held in memory (the roster isn't changed), accepts
// the proposal, and withdraws its tickets at the end. It never switches the runner, never touches the ceiling, the tree or a
// role's level, and makes no outside call or payment. Its team_runs rows stay, on withdrawn test tickets.
// Run on staging: php tools/team-tests/team-marketing-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved (nothing in ruleData changes)
$S = TeamRunner::STEPS['triage-marketing'];
check('rule: role marketing-director, team.triage-marketing, Manager, no department', $S[0] === 'marketing-director' && $S[2] === 'team.triage-marketing' && $S[3] === ['min' => 'manager', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['triage-marketing'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['triage-marketing'] === 0);
check('rule: code only (no STEP_AI entry)', !isset(TeamRunner::STEP_AI['triage-marketing']) && TeamRunner::route('triage-marketing', true) === 'code');
check('built: named in BUILT', TeamRunner::built('triage-marketing'));

// the rule without the database
$g = TeamRunner::marketingTriageFrom('Brand drift on the spring campaign', []);
check('brand: goes to the Brand & Campaign Strategists', $g['to'] === ['brand-strategists'] && $g['tier'] === 2);
check('brand: checks the zero-commission commitment', in_array('within the zero-commission commitment', $g['checks'], true));
$g = TeamRunner::marketingTriageFrom('SEO taxonomy for the signup funnel', []);
check('seo: goes to the SEO, Taxonomy & Funnel Analysts', $g['to'] === ['seo-analysts']);
check('seo: privacy-safe counts only', in_array('from privacy-safe counts only: no person named', $g['checks'], true));
$g = TeamRunner::marketingTriageFrom('A zero-commission campaign', []);
check('words about the mission: a flag for a person, not Tier 5', $g['flag'] === 'mission' && $g['tier'] === 2 && $g['territory'] === '');
$g = TeamRunner::marketingTriageFrom('Campaign price banner', ['table:orders']);
check('touching money: Tier 5, a Founder ruling', $g['tier'] === 5 && $g['territory'] === 'money');
check('the line reads plainly', str_starts_with(TeamRunner::marketingTriageLine($g), 'Tier 5; to Brand & Campaign Strategists'));

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'mkt-tests'; $made = [];

$m = GaugeTasks::add($pdo, 'area:mkt-test', 'Mkt test: SEO taxonomy for the campaign funnel ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $m;
$o = GaugeTasks::add($pdo, 'area:mkt-test', 'Mkt test: FAQ wording ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
$t = GaugeTasks::task($pdo, $m);
check('lane: the ticket is in the Marketing lane', TeamRoster::lane($pdo, $t) === 'marketing-director');
check('applies: a Marketing Work ticket', TeamRunner::applies($pdo, 'triage-marketing', $t));
check('applies: not another lane\'s ticket', !TeamRunner::applies($pdo, 'triage-marketing', GaugeTasks::task($pdo, $o)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $m]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $m)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$m]);

// a run proposes and writes nothing on the ticket
$role = ['id' => 0, 'slug' => 'marketing-director', 'name' => 'Marketing Director', 'status' => 'active', 'kind' => 'manager', 'acts_level' => 'manager', 'acts_dept' => '', 'reports_to' => ''];
$before = GaugeTasks::task($pdo, $m);
$line = TeamRunner::run($pdo, $before, 'triage-marketing', $role);
$r = TeamRunner::runs($pdo, $m, 1)[0] ?? [];
check('run: proposed, with its triage', ($r['state'] ?? '') === 'proposed' && str_contains((string) ($r['proposal'] ?? ''), '"seo-analysts"') && str_contains($line, 'Proposed triage'));
check('run: costs nothing', (int) ($r['cost_micros'] ?? 1) === 0);
$after = GaugeTasks::task($pdo, $m);
check('run: words, owner and priority unchanged', $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner'] && $after['priority'] === $before['priority']);
check('one triage per ticket: not proposed again', !TeamRunner::applies($pdo, 'triage-marketing', $after));
$u = ''; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $u = $x->getMessage(); }
check('undo: a proposal has nothing to undo', str_contains($u, 'Accept or Dismiss'));

// accept records it and still writes nothing on the ticket
$msg = TeamRunner::accept($pdo, (int) $r['id'], $who);
$acc = TeamRunner::get($pdo, (int) $r['id']);
check('accept: settled and recorded', $acc['settled_at'] !== null && str_starts_with($msg, 'Accepted:'));
$fin = GaugeTasks::task($pdo, $m);
check('accept: words, owner and priority unchanged', $fin['what'] === $before['what'] && $fin['owner'] === $before['owner'] && $fin['priority'] === $before['priority']);
$e = ''; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $e = $x->getMessage(); }
check('accept: a second Accept is refused', str_contains($e, 'already'));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'mkt-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Marketing Director agent do with my ticket?
It only suggests. When a Work ticket lands in the Marketing lane (brand, campaigns, SEO, taxonomy, funnels), the Marketing Director agent reads the ticket's own words and what it names, then proposes a triage once. The triage gives its tier, which specialists it goes to (Brand & Campaign Strategists, or SEO, Taxonomy & Funnel Analysts), and the checks they record, such as staying within the zero-commission commitment or using privacy-safe counts only. Nothing changes until a person presses Accept. Accepting writes one line in the logbook. Your ticket's words, owner and priority stay as they are. It never touches a ticket a person has, never moves money, costs nothing, and calls no outside service or paid AI. If you don't agree, press Dismiss and it won't suggest a triage for that ticket again.

## release.json
```json
{
  "ticket": "Agent online 37 (wave 4): Marketing Director (13)",
  "title": "Marketing Director's triage-marketing step: code, named in BUILT",
  "why": "Row 37 of handoffs/team-agents-rules.md: proposes a triage for a ticket in the Marketing lane (brand, campaigns, SEO, taxonomy, funnels), proposes at every ceiling, $0. Its rule entries are already live and approved; this adds only its code, so ruleData() and the fingerprint stay.",
  "changes": [
    {"what": "BUILT names triage-marketing", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): one triage proposal per open Work ticket in the Marketing lane", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): proposes the triage (tier, specialists, checks) through self::log, writes nothing on the ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): records the accepted triage in the logbook as the person's; no ticket field written", "where": "app/lib/TeamRunner.php"},
    {"what": "added marketingTriageFor, marketingTriageFrom, marketingTriageLine, marketingTriaged (SELECT only)", "where": "app/lib/TeamRunner.php"},
    {"what": "staging test of the step", "where": "tools/team-tests/team-marketing-db.php"}
  ],
  "notes": "DRAFT for a session to verify, test and zip-check. No migration, no new UPDATE or DELETE, nothing in ruleData() changed. undo() is unchanged: a proposal has no Undo (Accept or Dismiss). The role's Works words and its Permissions level (Manager, no department) are set by the session; the step can't run until the role has a level."
}
```

## Not verified
- Not run: the fingerprint is unchanged after this edit (compare before and after on staging).
- GaugeTasks::BOUNDARIES may have no 'mission' key; the code falls back to the key itself.
- Assumption: a ticket's History shows logbook lines that start with "Task #<id>".
- Access::canAs for team.triage-marketing at Manager with no department is not checked here.
- The test's team_runs rows stay behind on withdrawn test tickets.