Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'tier4-data'];
```

### CIO_SOURCE (added, after PM_SOURCE)
```php
    /** The source line the CIO's Tier 4 review tickets carry (so the review is never reviewed again by its own step). Not a rule: not in ruleData. */
    public const CIO_SOURCE = 'the CIO (Tier 4 review of task #';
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
        // the CIO's Tier 4 review: a Work ticket (never a Resolution: only the Founder answers one) that touches data or privacy,
        // once per ticket (open, accepted or dismissed), never one of its own review tickets
        if ($step === 'tier4-data') return $tk === 'work' && ($t['cleared_at'] ?? null) === null && ($t['undone_at'] ?? null) === null
            && !str_starts_with((string) ($t['source'] ?? ''), self::CIO_SOURCE) && !self::proposedBefore($pdo, (int) $t['id'], 'tier4-data')
            && self::tier4DataTouches(self::tier4DataTargets($t)) !== [];
        return false;
    }
```

### tier4DataTargets (added, after stallFor)
```php
    /**
     * What a ticket names for the CIO's review: its files, pages and job (TeamRoster::ticketTargets), and the SQL words that
     * mutate data (TERRITORIES['data']['sql']) written in capitals in its build brief or scope, as 'sql:<WORD>'.
     */
    public static function tier4DataTargets(array $t): array
    {
        $tg = TeamRoster::ticketTargets($t);
        $text = (string) ($t['build_brief'] ?? '') . "\n" . (string) ($t['in_scope'] ?? '');
        if (preg_match_all('/\b(' . implode('|', self::TERRITORIES['data']['sql']) . ')\b/', $text, $m)) foreach ($m[1] as $w) $tg[] = 'sql:' . $w;
        return array_values(array_unique($tg));
    }

    /** territory => the targets that touch it, for the data and privacy territories only (decisions/0180 §4, items 2 and 5). */
    public static function tier4DataTouches(array $targets): array
    {
        $out = [];
        foreach ($targets as $x) { $b = self::touches([(string) $x]); if ($b === 'data' || $b === 'privacy') $out[$b][] = (string) $x; }
        return $out;
    }

    /**
     * The CIO's Tier 4 review (decisions/0180 §4 and §5, role 6), in code ($0, our own records): what the ticket touches in data
     * and privacy, the CTO beside it (role 5), and the Prior Ruling Check: the decisions attached and the earlier Founder rulings
     * (Resolution tickets) in the same territory. null when it touches neither: nothing is proposed.
     */
    public static function tier4DataFor(PDO $pdo, array $t): ?array
    {
        $hit = self::tier4DataTouches(self::tier4DataTargets($t)); if (!$hit) return null;
        $id = (int) $t['id']; $terr = array_keys($hit); $all = GaugeTasks::decisions(); $adrs = [];
        foreach (GaugeTasks::adrs($pdo, $id) as $a) if ($a['adr'] !== 'none') $adrs[] = $a['adr'] . ' (' . ($all[$a['adr']]['title'] ?? 'not in the list') . ')';
        $prior = self::priorRulings($pdo, $terr, $id);
        $touch = array_values(array_unique(array_merge(...array_values($hit))));
        return ['territories' => $terr, 'touches' => $touch, 'with' => 'cto', 'decisions' => $adrs, 'prior' => $prior, 'check' => [
            'What it touches: ' . mb_substr(implode(', ', $touch), 0, 200),
            'Reviewed by the Chief Information Officer with the Chief Technology Officer (decisions/0180 §5)',
            'Prior Ruling Check: ' . ($prior ? implode('; ', array_map(fn ($p) => 'task #' . $p['id'] . ' (' . $p['territory'] . ', ' . $p['stage'] . ')', $prior)) : 'no earlier Founder ruling found in this territory'),
            'Decisions attached: ' . ($adrs ? implode('; ', $adrs) : 'none'),
            'Until the Tier 4 review is live (0180 R3), a change no prior ruling covers goes to the Founder (Tier 5)']];
    }

    /** Up to five earlier Founder rulings (Resolution tickets) whose brief names one of these territories as its boundary. */
    private static function priorRulings(PDO $pdo, array $territories, int $not): array
    {
        $out = [];
        try {
            // ASSUMPTION: control_gauge_tasks has 'what' and 'stage' columns (the queue's rows carry both; TeamRoster::lane reads SELECT *)
            $st = $pdo->prepare("SELECT id, what, stage FROM control_gauge_tasks WHERE ticket = 'resolution' AND undone_at IS NULL AND id <> ? ORDER BY id DESC LIMIT 100"); $st->execute([$not]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $b = (string) ((GaugeTasks::brief($pdo, (int) $r['id']) ?? [])['boundary'] ?? '');
                if (in_array($b, $territories, true)) $out[] = ['id' => (int) $r['id'], 'what' => mb_substr((string) $r['what'], 0, 120), 'stage' => (string) $r['stage'], 'territory' => $b];
                if (count($out) >= 5) break;
            }
        } catch (Throwable $x) {}
        return $out;
    }

    /** Has this step proposed on this ticket before (open, accepted or dismissed)? */
    private static function proposedBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return false; }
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
            if ($step === 'tier4-data') {   // proposes at every ceiling (STEP_AT); code only, $0; a person accepts
                $v = self::tier4DataFor($pdo, $t); if (!$v) return '';
                $n = count($v['prior']);
                return self::log($pdo, $role, $id, $step, 'what it touches, its decisions and the earlier rulings' . self::laneSeen($pdo, $t),
                    'Proposed: a Tier 4 review (' . implode(' and ', $v['territories']) . '), with the CTO; Prior Ruling Check: ' . ($n ? $n . ' earlier ruling' . ($n === 1 ? '' : 's') : 'none earlier'), 'proposed', '', $v,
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
        if ($r['step'] === 'tier4-data') {   // the review opens as its own Work ticket, a child in the same lane, created by the person who accepts; nothing on the ticket is written over
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to review.');
            $tid = (int) $t['id'];
            $why = mb_substr('Tier 4 review (decisions/0180 §4): ' . implode(' and ', (array) ($p['territories'] ?? [])) . '. ' . implode(' · ', array_map('strval', (array) ($p['check'] ?? []))) . ' (run #' . $rid . ')', 0, 1000);
            $cid = GaugeTasks::add($pdo, (string) $t['gauge'], 'Tier 4 review of task #' . $tid . ': ' . mb_substr((string) $t['what'], 0, 200), $why, self::CIO_SOURCE . $tid . ')', $who, 0, $tz, 'work', $tid);
            $settle();
            return 'Accepted: task #' . $cid . ' opened for the Tier 4 review, with the CTO, in its lane. Withdraw it on the queue to take it back.';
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
// tools/team-tests/team-cio-db.php — the CIO's tier4-data step against a database, ON STAGING ONLY. It makes its own tickets on
// gauge area:cio-test, runs the step as a test role row (never a test account), accepts its proposal, and withdraws every ticket
// at the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-cio-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule entries stay as approved (ruleData unchanged)
check('rule: role cio, team.tier4-data, Executive, no department', TeamRunner::STEPS['tier4-data'][0] === 'cio' && TeamRunner::STEPS['tier4-data'][2] === 'team.tier4-data'
    && TeamRunner::STEPS['tier4-data'][3] === ['min' => 'executive', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['tier4-data'])) === ['propose'] && count(TeamRunner::STEP_AT['tier4-data']) === count(TeamRunner::CEILINGS));
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['tier4-data'] === 0 && !isset(TeamRunner::STEP_AI['tier4-data']) && TeamRunner::route('tier4-data', true) === 'code');
check('built: named in BUILT', TeamRunner::built('tier4-data'));

// what it touches, without the database
$h = TeamRunner::tier4DataTouches(['lib:DbUpdates', 'path:/admin/people.php', 'lib:Orders', 'table:users']);
check('touches: data and privacy found', isset($h['data'], $h['privacy']) && in_array('table:users', $h['privacy'], true));
check('touches: money is not this step\'s', !isset($h['money']) && count($h) === 2);
check('touches: a FAQ page touches neither', TeamRunner::tier4DataTouches(['path:/faq.php']) === []);
$sq = TeamRunner::tier4DataTargets(['what' => 'x', 'why' => 'y', 'build_brief' => 'UPDATE listings SET a = 1; DROP TABLE tmp_x']);
check('targets: capital SQL mutations named', in_array('sql:UPDATE', $sq, true) && in_array('sql:DROP', $sq, true));
check('targets: "update the wording" is not SQL', !in_array('sql:UPDATE', TeamRunner::tier4DataTargets(['what' => 'update the wording', 'why' => '', 'build_brief' => 'update the label']), true));
check('touches: SQL mutation is data', isset(TeamRunner::tier4DataTouches($sq)['data']));

if (!Staging::here()) { echo "SKIP: database part is staging only\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'cio-tests'; $made = [];

// a Work ticket that names a privacy page and a data library; and a plain wording ticket
$a = GaugeTasks::add($pdo, 'area:cio-test', 'CIO test ' . uniqid(), 'Touches /admin/people.php and app/lib/DbUpdates.php', 'tests', $who, 0); $made[] = $a;
$plain = GaugeTasks::add($pdo, 'area:cio-test', 'CIO test plain ' . uniqid(), 'Fix a typo in a label', 'tests', $who, 0); $made[] = $plain;
$t = GaugeTasks::task($pdo, $a); $what = (string) $t['what'];
check('applies: a data and privacy Work ticket', TeamRunner::applies($pdo, 'tier4-data', $t));
check('applies: not a plain wording ticket', !TeamRunner::applies($pdo, 'tier4-data', GaugeTasks::task($pdo, $plain)));
check('applies: never a Resolution (a Founder ruling)', !TeamRunner::applies($pdo, 'tier4-data', ['ticket' => 'resolution'] + $t));
check('applies: never its own review ticket', !TeamRunner::applies($pdo, 'tier4-data', ['source' => TeamRunner::CIO_SOURCE . '1)'] + $t));
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(['owner' => 'A Person'] + $t));

$v = TeamRunner::tier4DataFor($pdo, $t);
check('review: names data and privacy', $v !== null && in_array('data', $v['territories'], true) && in_array('privacy', $v['territories'], true));
check('review: with the CTO', ($v['with'] ?? '') === 'cto' && str_contains(implode(' ', $v['check'] ?? []), 'Chief Technology Officer'));
check('review: carries the Prior Ruling Check', is_array($v['prior'] ?? null) && str_contains(implode(' ', $v['check']), 'Prior Ruling Check'));

// run as the CIO (a role row in memory, Executive, no department), proposes only
$role = ['slug' => 'cio', 'name' => 'Chief Information Officer', 'status' => 'active', 'kind' => 'executive', 'acts_level' => 'executive', 'acts_dept' => '', 'reports_to' => ''];
$line = TeamRunner::run($pdo, $t, 'tier4-data', $role);
$run = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
check('run: logged as a proposal', ($run['step'] ?? '') === 'tier4-data' && ($run['state'] ?? '') === 'proposed' && str_contains($line, 'Tier 4 review'));
check('run: it costs nothing', (int) ($run['cost_micros'] ?? -1) === 0);
check('run: the ticket is not changed by a proposal', (string) GaugeTasks::task($pdo, $a)['what'] === $what && (string) GaugeTasks::task($pdo, $a)['owner'] === (string) $t['owner']);
check('applies: once per ticket', !TeamRunner::applies($pdo, 'tier4-data', GaugeTasks::task($pdo, $a)));
$undoRefused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
check('undo: a proposal has nothing to undo', $undoRefused);

// a person accepts: a review ticket opens as a child, the original's words untouched
$msg = TeamRunner::accept($pdo, (int) $run['id'], $who);
preg_match('/task #(\d+)/', $msg, $m); $cid = (int) ($m[1] ?? 0); if ($cid) $made[] = $cid;
$c = $cid ? GaugeTasks::task($pdo, $cid) : null;
check('accept: a review ticket opened', $c !== null && (int) $c['parent_id'] === $a && str_starts_with((string) $c['source'], TeamRunner::CIO_SOURCE . $a));
check('accept: never over a person\'s words', (string) GaugeTasks::task($pdo, $a)['what'] === $what);
check('accept: the review ticket is not reviewed again', $c === null || !TeamRunner::applies($pdo, 'tier4-data', $c));
$again = false; try { TeamRunner::accept($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second Accept is refused', $again);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'cio-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Chief Information Officer's agent do when a ticket changes data or privacy?
When a Work ticket names something in the data or privacy areas, the Chief Information Officer's agent suggests a Tier 4 review on that ticket. This covers a migration that updates, deletes, drops or renames, the database update tools, sign-in, staff logins, member accounts, messages or contact details. The suggestion lists what the ticket touches and says the Chief Technology Officer reviews it alongside. It also runs the Prior Ruling Check, which lists the decisions attached to the ticket and any earlier Founder rulings in the same area. It never changes the ticket, never takes one a person has, never answers a Founder ruling, moves no money and costs nothing. If you press Accept, a "Tier 4 review of task #…" ticket opens under the original, in the same lane. You can withdraw it on the queue to take it back. If you press Dismiss, nothing changes, and the agent doesn't suggest it again for that ticket. Until the Tier 4 review is fully live, a change that no earlier ruling covers still goes to the Founder.

## release.json
```json
{
  "ticket": "Agent online 32 (wave 4): Chief Information Officer (6), step tier4-data",
  "title": "The CIO proposes the Tier 4 review of a data or privacy change, with the CTO and the Prior Ruling Check",
  "why": "Row 32 of handoffs/team-agents-rules.md, already in TeamRunner's rules (STEPS, STEP_AT, STEP_COST_MICROS) under the Founder's one approval. This release adds only the step's code and names it in BUILT, so ruleData() and the fingerprint stay as approved.",
  "changes": [
    {"what": "BUILT names tier4-data", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "CIO_SOURCE: the source line its review tickets carry, so it never reviews its own", "where": "app/lib/TeamRunner.php (after PM_SOURCE)"},
    {"what": "applies(): a Work ticket, not a person's, touching data or privacy, once per ticket", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "tier4DataTargets, tier4DataTouches, tier4DataFor, priorRulings, proposedBefore: the review and the Prior Ruling Check from our own records, $0", "where": "app/lib/TeamRunner.php (after stallFor)"},
    {"what": "run(): proposes the review through self::log, never acts", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "accept(): opens a child 'Tier 4 review' Work ticket in the same lane; withdrawable on the queue", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "Database test for the step", "where": "tools/team-tests/team-cio-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run, not tested, not zip-checked. No migration, no new SQL UPDATE or DELETE. The step runs only once the cio role holds Executive (set by the session under the Founder's ruling of 2026-11-28) and is active. undo() is unchanged: the step only proposes, so its runs are never 'done'."
}
```

## Not verified
- Nothing here has been run. The fingerprint is unchanged by reading only, so the session needs to confirm it with `fingerprint()` before and after.
- The code assumes `control_gauge_tasks` has `what` and `stage`, and that a Resolution brief's `boundary` holds the territory key.
- The code assumes `GaugeTasks::add` accepts a why of up to 1000 characters.
- The test's in-memory role assumes `Access::canAs('team.tier4-data', 'executive', '', …)` allows it.
- The test leaves its `team_runs` rows and logbook lines on staging. Only its tickets are withdrawn.